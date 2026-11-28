<?php

declare(strict_types=1);

namespace Tests\Feature\AiConnector;

use App\Infrastructure\Models\User;
use Illuminate\Support\Facades\Gate;

/** The gates of the Inertia application: any signed-in user connects an assistant, only an admin manages everybody's. */
final class SignedInUsersTest extends AiConnectorTestCase
{
    public function test_a_user_without_the_admin_flag_connects_an_assistant(): void
    {
        $token = $this->connectAssistant(User::factory()->create(['is_admin' => false]));

        $this->callTool($token, 'whoami')->assertOk();
    }

    public function test_only_an_admin_manages_the_connections_of_others(): void
    {
        self::assertFalse(Gate::forUser(User::factory()->create())->allows('manage-ai-connections'));
        self::assertTrue(Gate::forUser(User::factory()->create(['is_admin' => true]))->allows('manage-ai-connections'));
    }

    public function test_a_guest_of_the_consent_screen_signs_in_at_the_fortify_login(): void
    {
        $this->get('/oauth/authorize?' . http_build_query([
            'client_id' => $this->registerClient(),
            'response_type' => 'code',
            'redirect_uri' => self::REDIRECT_URI,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', 'verifier', true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]))
            ->assertRedirect(route('login'));
    }
}
