<?php

namespace Tests\Feature;

use App\Enums\UserStatusEnum;
use App\Models\User;
use App\Models\UserAddon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Tests\TestCase;

class UpdateAuthUserTest extends TestCase
{
    use RefreshDatabase;

    private function createActiveUser(array $attributes = []): User
    {
        return User::factory()->create([
            'status' => UserStatusEnum::ACTIVE->value,
            ...$attributes,
        ]);
    }

    public function test_uploading_profile_picture_stores_file_creates_user_addon_and_is_returned_by_me(): void
    {
        Storage::fake('public');

        $user = $this->createActiveUser();
        Passport::actingAs($user);

        $file = UploadedFile::fake()->image('avatar.jpg', 200, 200);

        $response = $this->post('/api/update-me', [
            '_method' => 'PUT',
            'name' => 'Updated Name',
            'profile_picture' => $file,
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.name', 'Updated Name');

        $storedPath = (string) $response->json('data.user.profile_path');

        $this->assertStringStartsWith('profiles/', $storedPath);
        $response->assertJsonPath('data.user.profile_url', Storage::disk('public')->url($storedPath));
        Storage::disk('public')->assertExists($storedPath);

        $this->assertDatabaseHas('user_addons', [
            'user_id' => $user->id,
            'profile_path' => $storedPath,
        ]);

        $meResponse = $this->getJson('/api/me');

        $meResponse->assertOk()
            ->assertJsonPath('data.profile_path', $storedPath)
            ->assertJsonPath('data.profile_url', Storage::disk('public')->url($storedPath));
    }

    public function test_replacing_existing_local_profile_picture_updates_single_row_and_deletes_old_file(): void
    {
        Storage::fake('public');

        $user = $this->createActiveUser();
        Passport::actingAs($user);

        $oldPath = UploadedFile::fake()->image('old.png')->store('profiles', 'public');
        Storage::disk('public')->assertExists($oldPath);

        UserAddon::query()->create([
            'user_id' => $user->id,
            'profile_path' => $oldPath,
        ]);

        $newFile = UploadedFile::fake()->image('new.png', 150, 150);

        $response = $this->post('/api/update-me', [
            '_method' => 'PUT',
            'profile_picture' => $newFile,
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $newPath = (string) $response->json('data.user.profile_path');

        $this->assertNotSame($oldPath, $newPath);
        $this->assertStringStartsWith('profiles/', $newPath);
        $response->assertJsonPath('data.user.profile_url', Storage::disk('public')->url($newPath));

        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);

        $this->assertDatabaseCount('user_addons', 1);
        $this->assertDatabaseHas('user_addons', [
            'user_id' => $user->id,
            'profile_path' => $newPath,
        ]);
    }

    public function test_replacing_google_url_profile_path_with_uploaded_image_succeeds(): void
    {
        Storage::fake('public');

        $user = $this->createActiveUser();
        Passport::actingAs($user);

        UserAddon::query()->create([
            'user_id' => $user->id,
            'profile_path' => 'https://lh3.googleusercontent.com/a/google-photo',
        ]);

        $newFile = UploadedFile::fake()->image('uploaded.jpg', 120, 120);

        $response = $this->post('/api/update-me', [
            '_method' => 'PUT',
            'profile_picture' => $newFile,
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $storedPath = (string) $response->json('data.user.profile_path');

        $this->assertStringStartsWith('profiles/', $storedPath);
        $response->assertJsonPath('data.user.profile_url', Storage::disk('public')->url($storedPath));
        Storage::disk('public')->assertExists($storedPath);

        $this->assertDatabaseCount('user_addons', 1);
        $this->assertDatabaseHas('user_addons', [
            'user_id' => $user->id,
            'profile_path' => $storedPath,
        ]);
    }

    public function test_rejects_non_image_profile_picture_with_validation_error(): void
    {
        Storage::fake('public');

        $user = $this->createActiveUser();
        Passport::actingAs($user);

        $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $response = $this->post('/api/update-me', [
            '_method' => 'PUT',
            'profile_picture' => $file,
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['profile_picture']);

        $this->assertDatabaseCount('user_addons', 0);
    }

    public function test_rejects_profile_picture_larger_than_4mb_with_validation_error(): void
    {
        Storage::fake('public');

        $user = $this->createActiveUser();
        Passport::actingAs($user);

        $oversizedFile = UploadedFile::fake()->image('oversized.jpg')->size(4097);

        $response = $this->post('/api/update-me', [
            '_method' => 'PUT',
            'profile_picture' => $oversizedFile,
        ], [
            'Accept' => 'application/json',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['profile_picture']);

        $this->assertDatabaseCount('user_addons', 0);
    }

    public function test_updating_name_and_phone_only_preserves_existing_profile_path(): void
    {
        Storage::fake('public');

        $user = $this->createActiveUser([
            'name' => 'Old Name',
            'phone' => '010000000',
        ]);
        Passport::actingAs($user);

        $existingPath = UploadedFile::fake()->image('existing.jpg')->store('profiles', 'public');

        UserAddon::query()->create([
            'user_id' => $user->id,
            'profile_path' => $existingPath,
        ]);

        $response = $this->putJson('/api/update-me', [
            'name' => 'New Name',
            'phone' => '099888777',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.name', 'New Name')
            ->assertJsonPath('data.user.phone', '099888777')
            ->assertJsonPath('data.user.profile_path', $existingPath)
            ->assertJsonPath('data.user.profile_url', Storage::disk('public')->url($existingPath));

        Storage::disk('public')->assertExists($existingPath);
        $this->assertDatabaseHas('user_addons', [
            'user_id' => $user->id,
            'profile_path' => $existingPath,
        ]);
    }
}
