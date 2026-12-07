<?php

namespace Database\Factories;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds conversation records for automated tests using Laravel factories.
 *
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    /**
     * Returns default values for a new conversation fixture. Laravel persists the fixture only
     * when the caller requests creation.
     */
    public function definition(): array
    {
        return [
            'client_id' => User::factory()->client(),
            'provider_user_id' => User::factory()->provider(),
            'booking_id' => null,
            'client_unread_count' => 0,
            'provider_unread_count' => 0,
            'last_message_at' => null,
        ];
    }
}
