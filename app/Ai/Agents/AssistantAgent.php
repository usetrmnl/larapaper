<?php

namespace App\Ai\Agents;

use App\Ai\Tools\AssistantMcpTool;
use App\Mcp\Servers\McpServer;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasSkills;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Promptable;
use Laravel\Ai\Providers\Tools\ProviderTool;
use Laravel\Mcp\Server\Attributes\Instructions;
use ReflectionClass;
use Stringable;

#[MaxSteps(15)]
class AssistantAgent implements Agent, Conversational, HasSkills, HasTools
{
    use Promptable;
    use RemembersConversations;

    /**
     * Get the instructions that the agent should follow.
     */
    public function instructions(): Stringable|string
    {
        $serverInstructions = (new ReflectionClass(McpServer::class))
            ->getAttributes(Instructions::class)[0]
            ->newInstance()
            ->value;

        return implode("\n\n", [
            'You are the LaraPaper assistant. LaraPaper manages TRMNL e-ink devices, playlists and plugins. You help the user build and fix recipe plugins and manage the playlists of their devices with the tools below.',
            'Keep answers short. Format them in Markdown and put markup in fenced code blocks.',
            'Load the trmnl-framework-v3 skill before you write or fix recipe markup.',
            $serverInstructions,
        ]);
    }

    /**
     * Get the text model the agent uses, or null to use the provider's default.
     */
    public function model(): ?string
    {
        return config('ai.assistant_model') ?: null;
    }

    /**
     * Get the tools available to the agent.
     *
     * @return list<Agent|Tool|ProviderTool>
     */
    public function tools(): iterable
    {
        /** @var list<class-string<\Laravel\Mcp\Server\Tool>> $toolClasses */
        $toolClasses = (new ReflectionClass(McpServer::class))->getProperty('tools')->getDefaultValue();

        return array_map(
            fn (string $toolClass): AssistantMcpTool => new AssistantMcpTool(app($toolClass)),
            $toolClasses,
        );
    }

    /**
     * Get the skills available to the agent.
     *
     * @return list<string>
     */
    public function skills(): iterable
    {
        return [resource_path('skills')];
    }
}
