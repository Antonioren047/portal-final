<?php

class IngestService
{
    public function process(int $fileId, int $userId): void
    {
        $pdo = Connection::get();
        $file = $this->loadFile($fileId);
        if (!$file) {
            throw new RuntimeException('Archivo no encontrado');
        }

        $this->markProcessing($fileId);
        try {
            $path = $this->storageRoot() . '/' . $file['storage_path'];
            $pages = $this->extract($path, $file['mime_type']);
            $chunks = (new ChunkService())->splitPages($pages);
            if (!$chunks) {
                throw new RuntimeException('No se generaron chunks de contenido.');
            }

            $pdo->beginTransaction();
            $pdo->prepare('UPDATE file_chunks SET active = false WHERE file_id = :file_id')->execute([':file_id' => $fileId]);
            $insert = $pdo->prepare(
                'INSERT INTO file_chunks (file_id, file_version_id, group_id, page_number, chunk_index, content, metadata_json,
                 policy_status, policy_effective_date, policy_expiration_date, active)
                 VALUES (:file_id, :file_version_id, :group_id, :page_number, :chunk_index, :content, :metadata_json,
                 :policy_status, :policy_effective_date, :policy_expiration_date, true)'
            );
            foreach ($chunks as $index => $chunk) {
                $insert->execute([
                    ':file_id' => $fileId,
                    ':file_version_id' => $file['current_version_id'],
                    ':group_id' => $file['group_id'],
                    ':page_number' => $chunk['page'],
                    ':chunk_index' => $index,
                    ':content' => $chunk['content'],
                    ':metadata_json' => json_encode(['source' => $chunk['source']], JSON_UNESCAPED_UNICODE),
                    ':policy_status' => $file['policy_status'],
                    ':policy_effective_date' => $file['policy_effective_date'],
                    ':policy_expiration_date' => $file['policy_expiration_date'],
                ]);
            }

            $vector = $this->tryVectorIndex($file, $chunks);
            $pdo->prepare(
                "UPDATE files SET status = 'indexed', processing_error = null, openai_file_id = :openai_file_id,
                 vector_store_id = :vector_store_id, updated_at = now() WHERE id = :id"
            )->execute([
                ':id' => $fileId,
                ':openai_file_id' => $vector['openai_file_id'] ?? $file['openai_file_id'],
                ':vector_store_id' => $vector['vector_store_id'] ?? $file['vector_store_id'],
            ]);
            $pdo->prepare("UPDATE file_versions SET status = 'indexed', processing_error = null, openai_file_id = :openai_file_id, vector_store_id = :vector_store_id WHERE id = :id")
                ->execute([
                    ':id' => $file['current_version_id'],
                    ':openai_file_id' => $vector['openai_file_id'] ?? null,
                    ':vector_store_id' => $vector['vector_store_id'] ?? null,
                ]);
            AuditService::log($userId, 'process_file', 'file', $fileId, ['chunks' => count($chunks)]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->markError($fileId, (int) $file['current_version_id'], $exception->getMessage());
            throw $exception;
        }
    }

    private function extract(string $path, string $mime): array
    {
        if ($mime === 'application/pdf') {
            return (new PdfService())->extractPages($path);
        }
        if (str_starts_with($mime, 'image/')) {
            return [[
                'page' => null,
                'content' => (new ImageVisionService())->extract($path),
                'source' => 'openai_vision',
            ]];
        }
        throw new RuntimeException('Tipo de archivo no procesable.');
    }

    private function tryVectorIndex(array $file, array $chunks): array
    {
        try {
            $tmp = tempnam(sys_get_temp_dir(), 'sr_chunks_') . '.txt';
            file_put_contents($tmp, implode("\n\n", array_column($chunks, 'content')));
            $result = (new VectorService())->indexTextFile($tmp, 'file-' . $file['id']);
            @unlink($tmp);
            return $result;
        } catch (Throwable $exception) {
            return [];
        }
    }

    private function loadFile(int $fileId): ?array
    {
        $stmt = Connection::get()->prepare('SELECT * FROM files WHERE id = :id AND deleted_at IS NULL');
        $stmt->execute([':id' => $fileId]);
        $file = $stmt->fetch();
        return $file ?: null;
    }

    private function markProcessing(int $fileId): void
    {
        Connection::get()->prepare("UPDATE files SET status = 'processing', processing_error = null, updated_at = now() WHERE id = :id")
            ->execute([':id' => $fileId]);
    }

    private function markError(int $fileId, int $versionId, string $message): void
    {
        Connection::get()->prepare("UPDATE files SET status = 'error', processing_error = :error, updated_at = now() WHERE id = :id")
            ->execute([':id' => $fileId, ':error' => $message]);
        Connection::get()->prepare("UPDATE file_versions SET status = 'error', processing_error = :error WHERE id = :id")
            ->execute([':id' => $versionId, ':error' => $message]);
    }

    private function storageRoot(): string
    {
        $path = Env::get('STORAGE_PATH', '../storage');
        if (str_contains($path, ':')) {
            return rtrim($path, '/\\');
        }
        return rtrim(dirname(__DIR__, 2) . '/' . $path, '/\\');
    }
}
