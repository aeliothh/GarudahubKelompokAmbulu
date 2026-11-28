<?php

namespace Tests\Feature;

use App\Models\Bid;
use App\Models\Project;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RatingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Membuat user untuk kebutuhan pengujian.
     */
    private function makeUser(string $role, string $nama): User
    {
        return User::factory()->create([
            'nama' => $nama,
            'role' => $role,
        ]);
    }

    /**
     * Membuat proyek selesai beserta developer pemenang.
     */
    private function makeCompletedProjectWithWinner(
        User $client,
        User $developer,
        string $judul = 'Proyek Testing'
    ): Project {

        $project = Project::create([
            'client_id' => $client->id,
            'judul' => $judul,
            'deskripsi' => 'Proyek untuk pengujian Rating Developer.',
            'kategori' => 'Web',
            'budget_min' => 100000,
            'budget_max' => 500000,
            'batas_lelang' => today()->addDays(7),
            'status' => 'ditutup',
        ]);

        $project->completed_at = now();
        $project->save();

        Bid::create([
            'project_id' => $project->id,
            'developer_id' => $developer->id,
            'harga' => 300000,
            'durasi' => 7,
            'proposal' => 'Proposal pengujian developer.',
            'is_winner' => true,
        ]);

        return $project;
    }

    /**
     * Test 1:
     * Developer tidak boleh memberikan rating.
     */
    public function test_developer_cannot_submit_rating(): void
    {
        $client = $this->makeUser('klien', 'Klien Testing');
        $developer = $this->makeUser('developer', 'Developer Testing');

        $project = $this->makeCompletedProjectWithWinner(
            $client,
            $developer
        );

        $response = $this->actingAs($developer)
            ->post(route('ratings.store', $project), [
                'rating' => 5,
                'review' => 'Ulasan pengujian.',
            ]);

        $response->assertForbidden();

        $this->assertDatabaseCount('ratings', 0);
    }

    /**
     * Test 2:
     * Klien tidak boleh memberikan rating pada proyek
     * milik klien lain.
     */
    public function test_client_cannot_rate_another_clients_project(): void
    {
        $owner = $this->makeUser('klien', 'Pemilik Proyek');
        $anotherClient = $this->makeUser('klien', 'Klien Lain');
        $developer = $this->makeUser('developer', 'Developer Testing');

        $project = $this->makeCompletedProjectWithWinner(
            $owner,
            $developer
        );

        $response = $this->actingAs($anotherClient)
            ->post(route('ratings.store', $project), [
                'rating' => 5,
                'review' => 'Percobaan akses tidak sah.',
            ]);

        $response->assertForbidden();

        $this->assertDatabaseCount('ratings', 0);
    }

    /**
     * Test 3:
     * Proyek tidak boleh menerima rating lebih dari satu kali.
     */
    public function test_project_cannot_receive_duplicate_rating(): void
    {
        $client = $this->makeUser('klien', 'Klien Testing');
        $developer = $this->makeUser('developer', 'Developer Testing');

        $project = $this->makeCompletedProjectWithWinner(
            $client,
            $developer
        );

        // Rating pertama
        Rating::create([
            'project_id' => $project->id,
            'client_id' => $client->id,
            'developer_id' => $developer->id,
            'rating' => 5,
            'review' => 'Pekerjaan sangat baik.',
        ]);

        // Percobaan memberikan rating kedua
        $response = $this->actingAs($client)
            ->from(route('projects.show', $project))
            ->post(route('ratings.store', $project), [
                'rating' => 3,
                'review' => 'Percobaan rating kedua.',
            ]);

        $response->assertSessionHasErrors('rating');

        // Memastikan hanya ada satu rating
        $this->assertDatabaseCount('ratings', 1);
    }

    /**
     * Test 4:
     * Developer hanya boleh melihat rating miliknya sendiri.
     */
    public function test_developer_can_only_see_own_ratings(): void
    {
        $clientOne = $this->makeUser('klien', 'Klien Pertama');
        $clientTwo = $this->makeUser('klien', 'Klien Kedua');

        $developerOne = $this->makeUser('developer', 'Developer Pertama');
        $developerTwo = $this->makeUser('developer', 'Developer Kedua');

        $projectOne = $this->makeCompletedProjectWithWinner(
            $clientOne,
            $developerOne,
            'Proyek Developer Pertama'
        );

        $projectTwo = $this->makeCompletedProjectWithWinner(
            $clientTwo,
            $developerTwo,
            'Proyek Developer Kedua'
        );

        Rating::create([
            'project_id' => $projectOne->id,
            'client_id' => $clientOne->id,
            'developer_id' => $developerOne->id,
            'rating' => 5,
            'review' => 'Hasil pekerjaan sangat baik.',
        ]);

        Rating::create([
            'project_id' => $projectTwo->id,
            'client_id' => $clientTwo->id,
            'developer_id' => $developerTwo->id,
            'rating' => 4,
            'review' => 'Hasil pekerjaan baik.',
        ]);

        $response = $this->actingAs($developerOne)
            ->get(route('ratings.index'));

        $response->assertOk();

        $response->assertSee('Proyek Developer Pertama');
        $response->assertDontSee('Proyek Developer Kedua');

        $response->assertSee('Hasil pekerjaan sangat baik.');
        $response->assertDontSee('Hasil pekerjaan baik.');
    }

    /**
     * Test 5:
     * Ulasan yang mengandung HTML harus di-escape
     * ketika ditampilkan pada halaman Rating Saya.
     */
    public function test_rating_review_is_escaped_to_prevent_xss(): void
    {
        $client = $this->makeUser('klien', 'Klien Testing');
        $developer = $this->makeUser('developer', 'Developer Testing');

        $project = $this->makeCompletedProjectWithWinner(
            $client,
            $developer
        );

        $payload = '<script>alert("XSS")</script>';

        Rating::create([
            'project_id' => $project->id,
            'client_id' => $client->id,
            'developer_id' => $developer->id,
            'rating' => 5,
            'review' => $payload,
        ]);

        $response = $this->actingAs($developer)
            ->get(route('ratings.index'));

        $response->assertOk();

        // HTML harus ditampilkan sebagai teks, bukan tag aktif
        $response->assertSee(e($payload), false);
        $response->assertDontSee($payload, false);
    }

    /**
     * Test 6:
     * Proyek yang sudah memiliki pemenang tidak boleh diedit.
     */
    public function test_project_with_winner_cannot_be_edited(): void
    {
        $client = $this->makeUser('klien', 'Klien Testing');
        $developer = $this->makeUser('developer', 'Developer Testing');

        $project = $this->makeCompletedProjectWithWinner(
            $client,
            $developer
        );

        // Pengujian membuka halaman edit
        $editResponse = $this->actingAs($client)
            ->get(route('projects.edit', $project));

        $editResponse->assertRedirect(route('projects.show', $project));
        $editResponse->assertSessionHasErrors('project');

        // Pengujian mengirim perubahan melalui request PUT
        $updateResponse = $this->actingAs($client)
            ->put(route('projects.update', $project), [
                'judul' => 'Judul Proyek Diubah',
                'deskripsi' => 'Percobaan mengubah proyek.',
                'kategori' => 'Web',
                'budget_min' => 100000,
                'budget_max' => 500000,
                'batas_lelang' => today()->addDays(7)->format('Y-m-d'),
                'status' => 'ditutup',
            ]);

        $updateResponse->assertRedirect(route('projects.show', $project));
        $updateResponse->assertSessionHasErrors('project');

        // Memastikan data proyek tidak berubah
        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'judul' => 'Proyek Testing',
        ]);
    }

    /**
     * Test 7:
     * Proyek yang sudah memiliki pemenang tidak boleh dihapus.
     */
    public function test_project_with_winner_cannot_be_deleted(): void
    {
        $client = $this->makeUser('klien', 'Klien Testing');
        $developer = $this->makeUser('developer', 'Developer Testing');

        $project = $this->makeCompletedProjectWithWinner(
            $client,
            $developer
        );

        $bid = $project->bids()->firstOrFail();

        $response = $this->actingAs($client)
            ->delete(route('projects.destroy', $project));

        $response->assertRedirect(route('projects.show', $project));
        $response->assertSessionHasErrors('project');

        // Memastikan proyek dan bidding tetap tersimpan
        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'judul' => 'Proyek Testing',
        ]);

        $this->assertDatabaseHas('bids', [
            'id' => $bid->id,
            'project_id' => $project->id,
            'is_winner' => true,
        ]);
    }

}
