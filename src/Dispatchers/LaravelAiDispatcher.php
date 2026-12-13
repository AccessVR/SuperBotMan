<?php

namespace OrchestrateXR\SuperBotMan\Dispatchers;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Responses\AgentResponse;
use OrchestrateXR\SuperBotMan\AgentRunResult;
use OrchestrateXR\SuperBotMan\Contracts\AgentDispatcher;
use OrchestrateXR\SuperBotMan\ConversationParticipant;

/**
 * Default dispatcher backed by the official Laravel AI SDK
 * (laravel/ai). The SDK's API: agent classes implement
 * Laravel\Ai\Contracts\Agent (typically via the Promptable trait,
 * plus RemembersConversations for chat history). The conversation
 * methods forUser($user) / continue($id, as: $user) live on the
 * RemembersConversations trait — instance methods, not static.
 *
 * If laravel/ai isn't installed (or a host app uses a different
 * agent framework), bind a different AgentDispatcher implementation
 * in the container.
 */
class LaravelAiDispatcher implements AgentDispatcher
{
    public function dispatch(
        string $agentClass,
        string $prompt,
        Authenticatable $user,
        ?string $conversationId = null,
    ): AgentRunResult {
        if (! interface_exists(Agent::class)) {
            throw new \RuntimeException(
                'laravel/ai is not installed. Either composer require laravel/ai '.
                'or bind a custom AgentDispatcher implementation.'
            );
        }

        /** @var Agent $agent */
        $agent = app($agentClass);

        $participant = ConversationParticipant::of($user);

        if ($conversationId) {
            $agent->continue($conversationId, $participant);
        } else {
            $agent->forUser($participant);
        }

        /** @var AgentResponse $response */
        $response = $agent->prompt($prompt);

        return new AgentRunResult(
            text: $this->replyText($response),
            conversationId: (string) ($response->conversationId ?? ''),
        );
    }

    /**
     * A turn that reaches its step limit stops with tool calls it never
     * ran, usually mid-sentence ("Let me pull a bit more detail…").
     * Saying so, and that the visitor can have it carry on, beats leaving
     * them to guess whether it finished.
     */
    protected function replyText(AgentResponse $response): string
    {
        $text = (string) $response->text;

        if (! $this->ranOutOfSteps($response)) {
            return $text;
        }

        return trim($text."\n\n".config('super-botman.stepLimitNotice'));
    }

    /**
     * A turn finishes on a step that asks for no tools. One whose last step
     * still asked for some was stopped by its limit: the SDK answers those
     * calls itself, saying the limit was reached, without running them.
     */
    protected function ranOutOfSteps(AgentResponse $response): bool
    {
        return filled($response->steps->last()?->toolCalls);
    }
}
