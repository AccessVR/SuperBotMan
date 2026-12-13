<?php

namespace OrchestrateXR\SuperBotMan;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Models\Conversation;

/**
 * Who a conversation belongs to, the way the Laravel AI SDK records it: a
 * participant type beside a participant id.
 *
 * An Eloquent user is handed to the SDK as itself, which records its morph
 * class and its key, whatever the key column is called. A user that isn't a
 * model has neither, so it is handed over as this adapter, whose `id` the
 * SDK reads.
 */
final readonly class ConversationParticipant
{
    public function __construct(public string|int $id) {}

    public static function of(Authenticatable $user): object
    {
        return $user instanceof Model ? $user : new self($user->getAuthIdentifier());
    }

    /**
     * The columns that name a conversation's owner, for a row written
     * beside the SDK's own.
     *
     * @return array{participant_type: string, participant_id: string|int}
     */
    public static function columns(Authenticatable $user): array
    {
        $participant = self::of($user);

        return [
            'participant_type' => Conversation::participantType($participant),
            'participant_id' => Conversation::participantKey($participant),
        ];
    }
}
