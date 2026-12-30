<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Publishing an app under another number than the one inside made every till update over and over. */
class AppReleaseTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_version_must_be_the_one_of_the_file(): void
    {
        Storage::fake('public');
        $this->actingAs(User::where('company_id', 1)->where('role', 'Admin')->orderByDesc('id')->firstOrFail());
        $form = fn (string $v) => ['platform' => 'windows', 'channel' => 'beta', 'version' => $v, 'rollout_percent' => 1,
            'package' => UploadedFile::fake()->create('Gokatale-POS-Setup-1.3.2.exe', 5)];
        $this->post('/superadmin/releases', $form('2.9.0'))->assertSessionHasErrors('version');
        $this->assertDatabaseMissing('gk_app_releases', ['platform' => 'windows', 'channel' => 'beta', 'version' => '2.9.0']);
        $this->withoutExceptionHandling()->post('/superadmin/releases', $form('1.3.2.0'))->assertSessionHasNoErrors();
    }

    public function test_old_versions_and_their_files_can_be_deleted(): void
    {
        Storage::fake('public');
        $this->actingAs(User::where('company_id', 1)->where('role', 'Admin')->orderByDesc('id')->firstOrFail());
        DB::table('gk_app_releases')->delete();
        foreach (['1.2.0' => 1, '2.9.0' => 1, '3.0.0' => 1, '3.1.0' => 0] as $v => $live) {
            Storage::disk('public')->put("releases/windows-$v.exe", 'x');
            \App\Models\AppRelease::create(['platform' => 'windows', 'channel' => 'stable', 'version' => $v, 'version_code' => \App\Models\AppRelease::versionCode($v), 'source' => 'upload',
                'download_url' => "https://example.test/storage/releases/windows-$v.exe", 'rollout_percent' => 100, 'is_published' => $live, 'is_mandatory' => 0, 'created_at' => now()]);
        }
        \App\Models\AppRelease::create(['platform' => 'android', 'channel' => 'stable', 'version' => '1.1', 'version_code' => 1010000, 'source' => 'link', 'download_url' => '/x.apk', 'rollout_percent' => 100, 'is_published' => 1, 'is_mandatory' => 0, 'created_at' => now()]);

        $this->get('/superadmin/releases')->assertOk()->assertSee('Delete old versions, keep the newest');
        $one = \App\Models\AppRelease::where('version', '1.2.0')->value('id');
        $this->delete("/superadmin/releases/$one/delete")->assertSessionHas('ok');
        Storage::disk('public')->assertMissing('releases/windows-1.2.0.exe');

        $this->delete('/superadmin/releases')->assertSessionHas('ok', 'Deleted: Windows 3.1.0, Windows 2.9.0.');
        $this->assertSame(['android 1.1', 'windows 3.0.0'], \App\Models\AppRelease::orderBy('platform')->get()->map(fn ($r) => "$r->platform $r->version")->all());
        $this->assertSame(['releases/windows-3.0.0.exe'], Storage::disk('public')->files('releases'));
    }
}
