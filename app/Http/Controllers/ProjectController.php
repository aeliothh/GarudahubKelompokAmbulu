<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProjectController extends Controller
{
    /**
     * Menampilkan daftar proyek.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $query = Project::with('client')
            ->withCount('bids');

        // Klien hanya melihat proyek miliknya
        if ($user->role === 'klien') {
            $query->where('client_id', $user->id);
        }

        // Developer hanya melihat proyek yang terbuka
        elseif ($user->role === 'developer') {
            $query->where('status', 'terbuka');
        }

        $projects = $query->latest()->paginate(10);

        return view('projects.index', compact('projects'));
    }

    /**
     * Menampilkan form tambah proyek.
     */
    public function create(): View
    {
        return view('projects.create');
    }

    /**
     * Menyimpan proyek baru.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'judul' => 'required|string|max:200',
            'deskripsi' => 'required|string',
            'kategori' => 'required|string|max:50',
            'budget_min' => 'required|integer|min:0|lte:budget_max',
            'budget_max' => 'required|integer|min:1|gte:budget_min',
            'batas_lelang' => 'required|date|after_or_equal:today',
        ]);

        // ID klien diambil dari akun yang sedang login
        $request->user()->projects()->create($validated);

        return redirect()
            ->route('projects.index')
            ->with('success', 'Proyek berhasil ditambahkan!');
    }

    /**
     * Menampilkan detail proyek.
     */
    public function show(Request $request, Project $project): View
    {
        $user = $request->user();

        // Klien hanya boleh melihat proyek miliknya
        if ($user->role === 'klien') {
            abort_unless(
                (int) $project->client_id === (int) $user->id,
                403
            );
        }

        // Developer boleh melihat proyek terbuka
        // atau proyek yang pernah diikuti melalui bidding
        elseif ($user->role === 'developer') {

            $hasSubmittedBid = $project->bids()
                ->where('developer_id', $user->id)
                ->exists();

            abort_unless(
                $project->status === 'terbuka' || $hasSubmittedBid,
                404
            );
        }

        // Role selain klien dan developer tidak diperbolehkan
        else {
            abort(403);
        }

        // Memuat relasi yang dibutuhkan halaman detail proyek
        $project->load([
            'client',
            'bids.developer',
            'rating.client',
            'rating.developer',
        ]);

        return view('projects.show', compact('project'));
    }

    /**
     * Menampilkan form edit proyek.
     */
    public function edit(
        Request $request,
        Project $project
    ): View|RedirectResponse {

        $this->authorizeClientOwner($request, $project);

        // Proyek yang sudah memiliki pemenang tidak dapat diedit
        if ($this->isProjectLocked($project)) {
            return redirect()
                ->route('projects.show', $project)
                ->withErrors([
                    'project' => 'Proyek tidak dapat diubah setelah developer dipilih sebagai pemenang.',
                ]);
        }

        return view('projects.edit', compact('project'));
    }

    /**
     * Memperbarui data proyek.
     */
    public function update(
        Request $request,
        Project $project
    ): RedirectResponse {

        $this->authorizeClientOwner($request, $project);

        $validated = $request->validate([
            'judul' => 'required|string|max:200',
            'deskripsi' => 'required|string',
            'kategori' => 'required|string|max:50',
            'budget_min' => 'required|integer|min:0|lte:budget_max',
            'budget_max' => 'required|integer|min:1|gte:budget_min',
            'batas_lelang' => 'required|date',
            'status' => 'required|in:terbuka,ditutup',
        ]);

        return DB::transaction(function () use (
            $project,
            $validated
        ): RedirectResponse {

            // Mengunci proyek selama proses pembaruan
            $lockedProject = Project::whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Memastikan proyek belum dikunci
            if ($this->isProjectLocked($lockedProject)) {
                return redirect()
                    ->route('projects.show', $lockedProject)
                    ->withErrors([
                        'project' => 'Proyek tidak dapat diubah setelah developer dipilih sebagai pemenang.',
                    ]);
            }

            $lockedProject->update($validated);

            return redirect()
                ->route('projects.index')
                ->with('success', 'Proyek berhasil diperbarui!');
        });
    }

    /**
     * Mengonfirmasi bahwa proyek telah selesai dikerjakan.
     */
    public function complete(
        Request $request,
        Project $project
    ): RedirectResponse {

        // Memastikan pengguna adalah klien pemilik proyek
        abort_unless(
            $request->user()->role === 'klien'
            && (int) $project->client_id === (int) $request->user()->id,
            403
        );

        return DB::transaction(function () use ($project) {

            // Mengunci proyek selama proses konfirmasi
            $lockedProject = Project::whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Proyek harus sudah ditutup
            if ($lockedProject->status !== 'ditutup') {
                return redirect()
                    ->route('projects.show', $lockedProject)
                    ->withErrors([
                        'project' => 'Proyek belum ditutup.',
                    ]);
            }

            // Mencegah konfirmasi berulang
            if ($lockedProject->completed_at !== null) {
                return redirect()
                    ->route('projects.show', $lockedProject)
                    ->withErrors([
                        'project' => 'Proyek sudah dikonfirmasi selesai.',
                    ]);
            }

            // Memastikan proyek memiliki developer pemenang
            $hasWinner = $lockedProject->bids()
                ->where('is_winner', true)
                ->exists();

            if (!$hasWinner) {
                return redirect()
                    ->route('projects.show', $lockedProject)
                    ->withErrors([
                        'project' => 'Proyek belum memiliki developer pemenang.',
                    ]);
            }

            // Menyimpan waktu penyelesaian proyek
            $lockedProject->completed_at = now();
            $lockedProject->save();

            return redirect()
                ->route('projects.show', $lockedProject)
                ->with('success', 'Proyek berhasil dikonfirmasi selesai!');
        });
    }

    /**
     * Menghapus proyek.
     */
    public function destroy(
        Request $request,
        Project $project
    ): RedirectResponse {

        $this->authorizeClientOwner($request, $project);

        return DB::transaction(function () use ($project) {

            // Mengunci proyek selama proses penghapusan
            $lockedProject = Project::whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Mencegah penghapusan proyek yang sudah memiliki
            // developer pemenang, penyelesaian, atau rating
            if ($this->isProjectLocked($lockedProject)) {
                return redirect()
                    ->route('projects.show', $lockedProject)
                    ->withErrors([
                        'project' => 'Proyek tidak dapat dihapus karena sudah memiliki developer terpilih.',
                    ]);
            }

            // Hapus penawaran terlebih dahulu agar relasi tetap aman
            $lockedProject->bids()->delete();
            $lockedProject->delete();

            return redirect()
                ->route('projects.index')
                ->with('success', 'Proyek berhasil dihapus!');
        });
    }

    /**
     * Memeriksa apakah proyek sudah tidak dapat diubah.
     */
    private function isProjectLocked(Project $project): bool
    {
        $hasWinner = $project->bids()
            ->where('is_winner', true)
            ->exists();

        $hasRating = $project->rating()->exists();

        return $hasWinner
            || $project->completed_at !== null
            || $hasRating;
    }

    /**
     * Memastikan proyek hanya dapat dikelola oleh pemiliknya.
     */
    private function authorizeClientOwner(
        Request $request,
        Project $project
    ): void {
        abort_unless(
            $request->user()->role === 'klien'
            && (int) $project->client_id === (int) $request->user()->id,
            403
        );
    }
}
