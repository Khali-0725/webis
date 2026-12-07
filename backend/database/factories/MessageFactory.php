<?php

namespace Database\Factories;

use App\Enums\ModerationStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds message records for automated tests using Laravel factories.
 *
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    /**
     * Returns default values for a new message fixture. Laravel persists the fixture only when the
     * caller requests creation.
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_id' => User::factory(),
            'body' => fake()->sentence(),
            'moderation_status' => ModerationStatus::Allowed,
            'read_at' => null,
        ];
    }

    /**
     * Returns a factory configured for the read state. The caller can build or save the resulting
     * fixture.
     */
    public function read(): static
    {
        return $this->state(fn () => ['read_at' => now()]);
    }

    /**
     * Returns a factory configured for the warned state. The caller can build or save the
     * resulting fixture.
     */
    public function warned(): static
    {
        return $this->state(fn () => ['moderation_status' => ModerationStatus::Warned]);
    }

    /**
     * Returns a factory configured for the flagged state. The caller can build or save the
     * resulting fixture.
     */
    public function flagged(): static
    {
        return $this->state(fn () => ['moderation_status' => ModerationStatus::Flagged]);
    }
}
