<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\Sync\UserSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresi cursor pull: `users.updated_at` menyimpan wall-time timezone aplikasi,
 * sedangkan cursor menyimpan UTC. Tanpa konversi balik ke timezone aplikasi,
 * hub dengan APP_TIMEZONE != UTC (mis. Asia/Jakarta) menggeser bound query
 * beberapa jam ke belakang sehingga paginasi pull berputar di halaman yang sama
 * dan perubahan terbaru (mis. reset password) tidak pernah sampai ke client.
 */
class SyncPullCursorTimezoneTest extends TestCase
{
    use RefreshDatabase;

    private function service(): UserSyncService
    {
        return app(UserSyncService::class);
    }

    private function seedUsers(int $count): array
    {
        $role = Role::firstOrCreate(['name' => 'user'], ['display_name' => 'User', 'description' => 'User']);

        $ids = [];

        for ($i = 0; $i < $count; $i++) {
            $user = User::create([
                'name' => 'User Pull '.$i,
                'username' => 'pull_user_'.$i,
                'email' => 'pull_user_'.$i.'@example.test',
                'password' => 'rahasia-'.$i,
                'role_id' => $role->id,
            ]);

            // Waktu unik dan berurutan supaya urutan pull deterministik.
            DB::table('users')->where('id', $user->id)->update([
                'updated_at' => now()->subMinutes(30)->addSeconds($i * 10)->format('Y-m-d H:i:s'),
            ]);

            $ids[] = $user->id;
        }

        return $ids;
    }

    public function test_pull_cursor_paginates_all_rows_when_app_timezone_is_not_utc(): void
    {
        config()->set('app.timezone', 'Asia/Jakarta');
        date_default_timezone_set('Asia/Jakarta');

        try {
            $this->seedUsers(6);

            $cursor = null;
            $seen = [];
            $pages = 0;

            do {
                $page = $this->service()->pull($cursor, 2);
                $pages++;

                foreach ($page['data'] as $row) {
                    $seen[] = $row['sso_id'];
                }

                $cursor = $page['meta']['next_cursor'];

                // Paginasi harus berhenti; loop tak berujung = bug cursor.
                $this->assertLessThan(10, $pages, 'Paginasi pull berputar tanpa akhir.');
            } while ($page['meta']['has_more']);

            $this->assertSame(
                User::withTrashed()->pluck('id')->sort()->values()->all(),
                collect($seen)->unique()->sort()->values()->all(),
                'Semua user harus terambil tepat satu kali.'
            );
        } finally {
            date_default_timezone_set('UTC');
        }
    }

    public function test_pull_cycle_after_cursor_reaches_newest_rows_in_non_utc_timezone(): void
    {
        config()->set('app.timezone', 'Asia/Jakarta');
        date_default_timezone_set('Asia/Jakarta');

        try {
            $ids = $this->seedUsers(5);

            // Sweep pertama (satu halaman penuh) lalu simpan cursor seperti client.
            $first = $this->service()->pull(null, 2);
            $this->assertTrue($first['meta']['has_more']);

            $cursor = $first['meta']['next_cursor'];

            // Lanjutkan sampai halaman terakhir siklus (dibatasi agar bug paginasi
            // gagal cepat alih-alih menggantung).
            $page = $this->service()->pull($cursor, 2);
            $guard = 0;
            while ($page['meta']['has_more']) {
                $guard++;
                $this->assertLessThan(10, $guard, 'Paginasi pull berputar tanpa akhir.');

                $page = $this->service()->pull($page['meta']['next_cursor'], 2);
            }

            // Reset password = baris terbaru disentuh.
            $target = $ids[0];
            DB::table('users')->where('id', $target)->update([
                'updated_at' => now()->format('Y-m-d H:i:s'),
                'sync_version' => 5,
            ]);

            // Siklus pull berikutnya memakai cursor `more=0` + overlap window.
            $next = $this->service()->pull($page['meta']['next_cursor'], 100);

            $pulledIds = array_column($next['data'], 'sso_id');
            $this->assertContains($target, $pulledIds, 'Baris yang baru diubah harus ikut ter-tarik pada siklus berikutnya.');
        } finally {
            date_default_timezone_set('UTC');
        }
    }

    public function test_pull_cursor_still_works_in_utc_timezone(): void
    {
        config()->set('app.timezone', 'UTC');
        date_default_timezone_set('UTC');

        $this->seedUsers(4);

        $page1 = $this->service()->pull(null, 2);
        $this->assertCount(2, $page1['data']);
        $this->assertTrue($page1['meta']['has_more']);

        $page2 = $this->service()->pull($page1['meta']['next_cursor'], 2);
        $this->assertNotEmpty($page2['data']);
        $this->assertEmpty(array_intersect(
            array_column($page1['data'], 'sso_id'),
            array_column($page2['data'], 'sso_id')
        ), 'Halaman pull tidak boleh duplikat.');
    }
}
