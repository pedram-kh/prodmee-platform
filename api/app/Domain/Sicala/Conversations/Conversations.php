<?php

namespace App\Domain\Sicala\Conversations;

use App\Domain\Sicala\Enums\MessageRole;
use App\Domain\Sicala\Models\CompanyConversation;
use App\Domain\Sicala\Models\Conversation;
use App\Domain\Sicala\Models\Message;
use App\Domain\Sicala\Models\UserConversation;
use App\Domain\Sicala\Models\UserMessage;
use App\Domain\Sicala\Support\Scope;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Conversations and their messages (P1-06, D7, C7). Every read is by owner: a conversation of
 * another person, or of the same person in another company, is a 404 (company conversations are
 * also behind the company scope).
 */
final class Conversations
{
    public function create(Scope $scope, string $door = 'slate'): Conversation
    {
        $conversation = $scope->isCompany() ? new CompanyConversation : new UserConversation;
        $conversation->fill(['user_id' => $scope->userId, 'door' => $door]);
        $conversation->save();

        return $conversation;
    }

    public function find(Scope $scope, string $id): Conversation
    {
        if (! Str::isUuid($id)) {
            throw new NotFoundHttpException;
        }
        $query = $scope->isCompany() ? CompanyConversation::query() : UserConversation::query();
        $conversation = $query->whereKey(strtolower($id))->where('user_id', $scope->userId)->first();
        if ($conversation === null) {
            throw new NotFoundHttpException;
        }

        return $conversation;
    }

    /** @return list<Conversation> newest first */
    public function list(Scope $scope, int $limit = 50): array
    {
        $query = $scope->isCompany() ? CompanyConversation::query() : UserConversation::query();

        return array_values($query->where('user_id', $scope->userId)
            ->orderByDesc('last_message_at')->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limit)->get()->all());
    }

    /** @param  list<array<string, mixed>>  $content */
    public function addMessage(Conversation $conversation, MessageRole $role, array $content, ?string $model = null, ?string $stopReason = null): Message
    {
        $class = $conversation::messageClass();
        $message = new $class;
        $message->fill(['conversation_id' => $conversation->id, 'role' => $role, 'content' => $content, 'model' => $model, 'stop_reason' => $stopReason]);
        if ($message instanceof UserMessage) {
            $message->user_id = $conversation->user_id;
        }
        $message->save();
        $conversation->last_message_at = now();
        $conversation->save();

        return $message;
    }

    /** @return list<Message> oldest first */
    public function messages(Conversation $conversation): array
    {
        $class = $conversation::messageClass();

        return array_values($class::query()->where('conversation_id', $conversation->id)
            ->orderBy('created_at')->orderBy('id')->get()->all());
    }

    /**
     * The history sent to the model: the stored messages in order, never anything the client sent
     * (I6 T4). A window keeps the last N messages, starting at a person's own message so tool calls
     * and their results stay paired.
     *
     * @return list<array{role: string, content: list<array<string, mixed>>}>
     */
    public function history(Conversation $conversation, int $window): array
    {
        $messages = $this->messages($conversation);
        if (count($messages) > $window) {
            $messages = array_slice($messages, -$window);
            while ($messages !== [] && $messages[0]->role !== MessageRole::User) {
                array_shift($messages);
            }
        }

        // Sent as the API accepts it, whatever a failed turn left behind (WireTranscript).
        return WireTranscript::repair(array_map(fn (Message $m) => $m->wire(), $messages));
    }
}
