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

        // Wrap the host's Authenticatable so the SDK's persistence
        // middleware always reads `->id` as the auth identifier,
        // regardless of the host User model's actual primary key
        // column name.
        $participant = new ConversationParticipant($user->getAuthIdentifier());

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
     * A turn that reaches its step limit stops with tool calls still
     * unanswered, usually mid-sentence ("Let me pull a bit more detail…").
     * Saying so, and that the visitor can have it carry on, beats leaving
     * them to guess whether it finished.
     */
    protected function replyText(AgentResponse $response): string
    {
        $text = (string) $response->text;

        $unanswered = $response->toolCalls->pluck('id')->diff($response->toolResults->pluck('id'));

        if ($unanswered->isEmpty()) {
            return $text;
        }

        return trim($text."\n\n".config('super-botman.stepLimitNotice'));
    }
}
