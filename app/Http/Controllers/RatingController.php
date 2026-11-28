<?php

namespace App\Http\Controllers;

use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RatingController extends Controller
{
    /**
     * Menyimpan rating dari klien kepada developer pemenang.
     */
    public function store(
        Request $request,
        Project $project
    ): RedirectResponse {

        // Memastikan pengguna merupakan klien
        abort_unless(
            $request->user()->role === 'klien',
            403
        );

        // Validasi input rating
        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'review' => 'nullable|string|max:2000',
        ]);

        return DB::transaction(function () use (
            $request,
            $project,
            $validated
        ): RedirectResponse {

            // Mengunci proyek selama proses pemberian rating
            $lockedProject = Project::whereKey($project->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Memastikan klien merupakan pemilik proyek
            abort_unless(
                (int) $lockedProject->client_id ===
                (int) $request->user()->id,
                403
            );

            // Proyek harus sudah ditutup
            if ($lockedProject->status !== 'ditutup') {
                return back()->withErrors([
                    'rating' => 'Proyek belum ditutup.',
                ]);
            }

            // Proyek harus sudah dikonfirmasi selesai
            if ($lockedProject->completed_at === null) {
                return back()->withErrors([
                    'rating' => 'Proyek harus dikonfirmasi selesai sebelum diberi rating.',
                ]);
            }

            // Mengambil developer yang memenangkan bidding
            $winner = $lockedProject->bids()
                ->where('is_winner', true)
                ->with('developer')
                ->first();

            // Memastikan proyek memiliki developer pemenang
            if (
                !$winner ||
                !$winner->developer ||
                $winner->developer->role !== 'developer'
            ) {
                return back()->withErrors([
                    'rating' => 'Developer pemenang tidak ditemukan.',
                ]);
            }

            // Memastikan proyek belum pernah diberi rating
            if ($lockedProject->rating()->exists()) {
                return back()->withErrors([
                    'rating' => 'Proyek ini sudah pernah diberi rating.',
                ]);
            }

            // Menyimpan rating melalui relasi proyek
            $lockedProject->rating()->create([
                'client_id' => $request->user()->id,
                'developer_id' => $winner->developer_id,
                'rating' => $validated['rating'],
                'review' => $validated['review'] ?? null,
            ]);

            return redirect()
                ->route('projects.show', $lockedProject)
                ->with('success', 'Rating berhasil diberikan kepada developer!');
        });
    }

    /**
     * Menampilkan daftar rating yang diterima developer.
     */
    public function index(Request $request): View
    {
        // Memastikan pengguna merupakan developer
        abort_unless(
            $request->user()->role === 'developer',
            403
        );

        // Mengambil seluruh rating milik developer
        $ratings = $request->user()
            ->ratingsReceived()
            ->with([
                'project:id,judul',
                'client:id,nama',
            ])
            ->latest()
            ->paginate(10);

        // Menghitung rata-rata rating
        $averageRating = $request->user()
            ->ratingsReceived()
            ->avg('rating');

        // Menghitung jumlah rating
        $totalRatings = $request->user()
            ->ratingsReceived()
            ->count();

        return view('ratings.index', compact(
            'ratings',
            'averageRating',
            'totalRatings'
        ));
    }
}
