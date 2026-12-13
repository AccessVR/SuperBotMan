<?php

namespace OrchestrateXR\SuperBotMan\Support;

use Illuminate\Support\Collection;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Storage\DatabaseConversationStore;

/**
 * The Laravel AI database store replays every tool call it saved alongside
 * whatever results it saved. Before Laravel AI 0.11 a turn that stopped at its
 * step limit saved the calls of its last step without their results, and the
 * provider then refused every later turn in that conversation ("tool_use ids
 * were found without tool_result blocks"), so one long turn ended the
 * conversation for good.
 *
 * Replaying only the calls and results that pair up keeps conversations saved
 * that way going. The agent loses nothing it had: an unanswered call never
 * told it anything.
 */
class PairedToolHistoryStore extends DatabaseConversationStore
{
    public function getLatestConversationMessages(string $conversationId, int $limit): Collection
    {
        $messages = parent::getLatestConversationMessages($conversationId, $limit)->values();

        return $messages
            ->flatMap(fn (Message $message, int $index) => $this->paired($message, $messages->get($index - 1), $messages->get($index + 1)))
            ->values();
    }

    /**
     * @return array<int, Message>
     */
    protected function paired(Message $message, ?Message $previous, ?Message $next): array
    {
        if ($message instanceof AssistantMessage && $message->toolCalls->isNotEmpty()) {
            $answered = $next instanceof ToolResultMessage ? $next->toolResults->pluck('id') : collect();
            $calls = $message->toolCalls->filter(fn (ToolCall $call) => $answered->contains($call->id))->values();

            if ($calls->isEmpty() && trim($message->content ?? '') === '') {
                return [];
            }

            return [new AssistantMessage($message->content ?? '', $calls)];
        }

        if ($message instanceof ToolResultMessage) {
            $asked = $previous instanceof AssistantMessage ? $previous->toolCalls->pluck('id') : collect();
            $results = $message->toolResults->filter(fn (ToolResult $result) => $asked->contains($result->id))->values();

            return $results->isEmpty() ? [] : [new ToolResultMessage($results)];
        }

        return [$message];
    }
}
