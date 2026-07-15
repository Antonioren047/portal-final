<?php

class VectorService
{
    public function indexTextFile(string $textPath, string $name): array
    {
        $client = new OpenAIClient();
        $file = $client->uploadFile($textPath);
        $store = $client->createVectorStore(Env::get('OPENAI_VECTOR_STORE_PREFIX', 'smart-rag') . '-' . $name);
        $client->attachFileToVectorStore($store['id'], $file['id']);
        return ['openai_file_id' => $file['id'] ?? null, 'vector_store_id' => $store['id'] ?? null];
    }
}
