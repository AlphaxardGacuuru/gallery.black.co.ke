<?php

namespace Database\Factories;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<EmailLog>
 */
class EmailLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'recipient' => fn (array $attributes) => User::query()->find($attributes['user_id'])?->email ?? fake()->safeEmail(),
            'subject' => fake()->sentence(4),
            'notification_type' => 'WelcomeNotification',
            'message_id' => Str::random(24).'@gallery.black.co.ke',
            'status' => EmailLog::STATUS_SENT,
        ];
    }
}
