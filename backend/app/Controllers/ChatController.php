<?php

class ChatController
{
    public function message(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        if (!RateLimiter::hit('chat', RateLimiter::clientKey((int) $user['id']), 30, 300)) {
            Response::json(['error' => 'Demasiadas consultas. Espera unos minutos antes de volver a preguntar.'], 429);
            return;
        }
        $data = $request->json();
        $question = trim((string) ($data['message'] ?? ''));
        $sessionId = (int) ($data['sessionId'] ?? 0);

        if ($question === '') {
            Response::json(['error' => 'Escribe una pregunta'], 422);
            return;
        }

        $sessionId = $sessionId > 0 ? $this->assertSession($sessionId, (int) $user['id']) : $this->createSession((int) $user['id'], $question);
        $this->saveMessage($sessionId, 'user', $question, []);

        $chunks = (new RetrievalService())->search($question, $user);
        $answer = (new AnswerService())->answer($question, $chunks);
        $references = AnswerService::isFallback($answer)
            ? []
            : (new CitationService())->references($chunks);

        $this->saveMessage($sessionId, 'assistant', $answer, $references);
        $this->touchSession($sessionId);
        AuditService::log((int) $user['id'], 'chat_message', 'chat_session', $sessionId, ['references' => count($references)]);

        Response::json([
            'sessionId' => $sessionId,
            'answer' => $answer,
            'references' => $references,
        ]);
    }

    public function sessions(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $stmt = Connection::get()->prepare(
            'SELECT id, title, created_at, updated_at FROM chat_sessions WHERE user_id = :user_id ORDER BY updated_at DESC'
        );
        $stmt->execute([':user_id' => $user['id']]);
        Response::json(['sessions' => $stmt->fetchAll()]);
    }

    public function show(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $sessionId = $this->assertSession((int) $request->params['id'], (int) $user['id']);
        $stmt = Connection::get()->prepare(
            'SELECT id, role, content, references_json, created_at FROM chat_messages WHERE session_id = :session_id ORDER BY id ASC'
        );
        $stmt->execute([':session_id' => $sessionId]);
        $messages = array_map(function (array $message): array {
            $message['references'] = json_decode($message['references_json'] ?? '[]', true) ?: [];
            unset($message['references_json']);
            return $message;
        }, $stmt->fetchAll());

        Response::json(['messages' => $messages]);
    }

    public function destroy(Request $request): void
    {
        AuthMiddleware::user($request);
        Response::json(['error' => 'El historial de chats no se puede borrar ni modificar'], 405);
    }

    private function createSession(int $userId, string $question): int
    {
        $title = trim($question);
        if (function_exists('mb_strlen') && mb_strlen($title, 'UTF-8') > 80) {
            $title = mb_substr($title, 0, 80, 'UTF-8') . '...';
        } elseif (strlen($title) > 80) {
            $title = substr($title, 0, 80) . '...';
        }

        $stmt = Connection::get()->prepare('INSERT INTO chat_sessions (user_id, title) VALUES (:user_id, :title) RETURNING id');
        $stmt->execute([':user_id' => $userId, ':title' => $title ?: 'Nueva conversacion']);
        return (int) $stmt->fetchColumn();
    }

    private function assertSession(int $sessionId, int $userId): int
    {
        $stmt = Connection::get()->prepare('SELECT id FROM chat_sessions WHERE id = :id AND user_id = :user_id');
        $stmt->execute([':id' => $sessionId, ':user_id' => $userId]);
        $id = $stmt->fetchColumn();
        if (!$id) {
            Response::json(['error' => 'Conversacion no encontrada'], 404);
            exit;
        }
        return (int) $id;
    }

    private function saveMessage(int $sessionId, string $role, string $content, array $references): void
    {
        $stmt = Connection::get()->prepare(
            'INSERT INTO chat_messages (session_id, role, content, references_json) VALUES (:session_id, :role, :content, :references_json)'
        );
        $stmt->execute([
            ':session_id' => $sessionId,
            ':role' => $role,
            ':content' => $content,
            ':references_json' => json_encode($references, JSON_UNESCAPED_UNICODE),
        ]);
    }

    private function touchSession(int $sessionId): void
    {
        Connection::get()->prepare('UPDATE chat_sessions SET updated_at = now() WHERE id = :id')->execute([':id' => $sessionId]);
    }
}
