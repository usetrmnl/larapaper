<?php

namespace Database\Factories;

use App\Ai\Agents\AssistantAgent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;

/**
 * @extends Factory<ConversationMessage>
 */
class ConversationMessageFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<ConversationMessage>
     */
    protected $model = ConversationMessage::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid7(),
            'conversation_id' => ConversationFactory::new(),
            'agent' => AssistantAgent::class,
            'role' => 'user',
            'content' => fake()->paragraph(),
            'attachments' => [],
            'steps' => [],
            'usage' => [],
            'meta' => [],
            'status' => MessageStatus::Completed,
        ];
    }

    /**
     * Configure the model factory.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (ConversationMessage $message): void {
            $message->participant_type = $message->conversation->participant_type;
            $message->participant_id = $message->conversation->participant_id;
        });
    }

    /**
     * Indicate that the message was written by the assistant.
     */
    public function assistant(): static
    {
        return $this->state(['role' => 'assistant']);
    }
}
