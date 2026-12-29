<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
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
}
