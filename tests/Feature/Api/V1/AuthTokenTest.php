<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\UsesScheduleApi;
use Tests\TestCase;

class AuthTokenTest extends TestCase
{
    use RefreshDatabase, UsesScheduleApi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->enableScheduleApi();
    }

    public function test_valid_credentials_return_a_device_token_that_expires_after_thirty_days(): void
    {
        $this->travelTo('2026-12-27 12:00:00');
        $user = User::factory()->create();

        $response = $this->signIn($user->email)
            ->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.expires_at', '2027-01-26T12:00:00Z');

        $token = $user->tokens()->sole();
        $this->assertSame('iPhone', $token->name);
        $this->assertSame(['schedule:extract'], $token->abilities);
        $this->assertStringNotContainsString($token->token, $response->json('data.token'));
        $this->withPlainToken($response->json('data.token'))->getJson($this->unknownExtraction())->assertNotFound();
        $this->travel(31)->days();
        $this->withPlainToken($response->json('data.token'))->getJson($this->unknownExtraction())->assertUnauthorized();
    }

    public function test_wrong_passwords_and_unknown_emails_return_the_same_401(): void
    {
        $user = User::factory()->create();
        $expected = ['error' => ['code' => 'invalid_credentials', 'message' => 'The email or password is incorrect.', 'details' => null]];

        $this->signIn($user->email, 'wrong')->assertUnauthorized()->assertExactJson($expected);
        $this->signIn('nobody@example.com')->assertUnauthorized()->assertExactJson($expected);

        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    #[DataProvider('ineligibleStates')]
    public function test_an_ineligible_account_gets_403_at_sign_in_and_with_an_existing_token(string $state): void
    {
        $user = User::factory()->{$state}()->create();

        $this->signIn($user->email)->assertForbidden()->assertJsonPath('error.code', 'account_ineligible');
        $this->assertDatabaseEmpty('personal_access_tokens');

        $this->withDeviceToken($user)->getJson($this->unknownExtraction())->assertForbidden()->assertJsonPath('error.code', 'access_denied');
    }

    /** @return array<string, array{string}> */
    public static function ineligibleStates(): array
    {
        return ['unverified' => ['unverified'], 'inactive' => ['inactive']];
    }

    public function test_a_missing_device_name_returns_422_with_details(): void
    {
        $this->postJson('/api/v1/auth/token', ['email' => 'a@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonPath('error.details.device_name.0', 'The device name field is required.');
    }

    public function test_repeated_sign_in_attempts_return_429_with_retry_after(): void
    {
        foreach (range(1, 5) as $attempt) {
            $this->signIn('nobody@example.com')->assertUnauthorized();
        }

        $this->signIn('NOBODY@example.com')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After')
            ->assertJsonPath('error.code', 'rate_limited');
    }

    public function test_signing_out_revokes_only_the_current_device(): void
    {
        $user = User::factory()->create();
        $phone = $user->createToken('iPhone', ['schedule:extract'])->plainTextToken;
        $tablet = $user->createToken('iPad', ['schedule:extract'])->plainTextToken;

        $this->withPlainToken($phone)->deleteJson('/api/v1/auth/token')->assertNoContent();

        $this->withPlainToken($phone)->getJson($this->unknownExtraction())->assertUnauthorized()->assertJsonPath('error.code', 'unauthenticated');
        $this->withPlainToken($tablet)->getJson($this->unknownExtraction())->assertNotFound();
    }

    public function test_a_password_change_and_an_account_deletion_revoke_every_device(): void
    {
        $changed = User::factory()->create();
        $changed->createToken('iPhone');
        $deleted = User::factory()->create();
        $deleted->createToken('iPhone');

        $changed->update(['password' => Hash::make('a-new-password')]);
        $deleted->delete();

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_a_token_without_the_extraction_ability_gets_403(): void
    {
        $token = User::factory()->create()->createToken('Other', ['other'])->plainTextToken;

        $this->withPlainToken($token)->getJson($this->unknownExtraction())->assertForbidden();
    }

    public function test_a_web_session_does_not_authenticate_the_api(): void
    {
        $this->actingAs(User::factory()->create(), 'web');

        $this->getJson($this->unknownExtraction())->assertUnauthorized();
    }

    public function test_the_api_returns_404_while_the_feature_is_off(): void
    {
        config(['features.schedule_api.enabled' => false]);

        $this->signIn(User::factory()->create()->email)->assertNotFound()->assertJsonPath('error.code', 'not_found');
    }

    private function signIn(string $email, string $password = 'password'): TestResponse
    {
        return $this->postJson('/api/v1/auth/token', ['email' => $email, 'password' => $password, 'device_name' => 'iPhone']);
    }

    private function unknownExtraction(): string
    {
        return '/api/v1/schedule-extractions/0b1f2c1e-6b0e-4a53-9f43-1f0f4b6b1a11';
    }
}
