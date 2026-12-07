<?php

namespace Database\Factories;

use App\Enums\ViolationAction;
use App\Enums\ViolationCategory;
use App\Enums\ViolationSeverity;
use App\Models\ChatViolation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Builds chat violation records for automated tests using Laravel factories.
 *
 * @extends Factory<ChatViolation>
 */
class ChatViolationFactory extends Factory
{
    protected $model = ChatViolation::class;

    /**
     * Returns default values for a new chat violation fixture. Laravel persists the fixture only
     * when the caller requests creation.
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'conversation_id' => null,
            'message_id' => null,
            'attempted_body' => 'Call me on 09171234567',
            'category' => ViolationCategory::PhoneNumber,
            'matched_rule' => 'ph_mobile_number',
            'severity' => ViolationSeverity::High,
            'action_taken' => ViolationAction::Blocked,
        ];
    }

    /**
     * Returns a factory configured for the warned state. The caller can build or save the
     * resulting fixture.
     */
    public function warned(): static
    {
        return $this->state(fn () => ['action_taken' => ViolationAction::Warned, 'severity' => ViolationSeverity::Low]);
    }

    /**
     * Returns a factory configured for the blocked state. The caller can build or save the
     * resulting fixture.
     */
    public function blocked(): static
    {
        return $this->state(fn () => ['action_taken' => ViolationAction::Blocked]);
    }
}
