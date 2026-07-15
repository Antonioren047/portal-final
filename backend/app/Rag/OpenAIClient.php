<?php

class OpenAIClient
{
    private string $apiKey;

    public function __construct()
    {
        $this->apiKey = Env::get('OPENAI_API_KEY', '');
        if ($this->apiKey === '') {
            throw new RuntimeException('Falta configurar OPENAI_API_KEY en el archivo .env');
        }
    }

    public function responses(array $payload): array
    {
        return $this->request('POST', 'https://api.openai.com/v1/responses', $payload);
    }

    public function textResponse(array $input, ?string $model = null): string
    {
        $response = $this->responses([
            'model' => $model ?: Env::get('OPENAI_CHAT_MODEL', 'gpt-4.1-mini'),
            'input' => $input,
        ]);

        return $this->extractText($response);
    }

    public function visionExtract(string $imagePath, string $prompt): string
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($imagePath) ?: 'image/png';
        $base64 = base64_encode(file_get_contents($imagePath));
        $response = $this->responses([
            'model' => Env::get('OPENAI_VISION_MODEL', 'gpt-4.1-mini'),
            'input' => [[
                'role' => 'user',
                'content' => [
                    ['type' => 'input_text', 'text' => $prompt],
                    ['type' => 'input_image', 'image_url' => "data:{$mime};base64,{$base64}"],
                ],
            ]],
        ]);

        return $this->extractText($response);
    }

    public function uploadFile(string $filePath): array
    {
        return $this->multipart('https://api.openai.com/v1/files', [
            'purpose' => 'assistants',
            'file' => new CURLFile($filePath),
        ]);
    }

    public function createVectorStore(string $name): array
    {
        return $this->request('POST', 'https://api.openai.com/v1/vector_stores', ['name' => $name]);
    }

    public function attachFileToVectorStore(string $vectorStoreId, string $fileId): array
    {
        return $this->request('POST', "https://api.openai.com/v1/vector_stores/{$vectorStoreId}/files", [
            'file_id' => $fileId,
        ]);
    }

    public function searchVectorStore(string $vectorStoreId, string $query): array
    {
        return $this->request('POST', "https://api.openai.com/v1/vector_stores/{$vectorStoreId}/search", [
            'query' => $query,
        ]);
    }

    private function request(string $method, string $url, array $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $this->apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 120,
        ]);
        return $this->execute($ch);
    }

    private function multipart(string $url, array $fields): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiKey],
            CURLOPT_POSTFIELDS => $fields,
            CURLOPT_TIMEOUT => 120,
        ]);
        return $this->execute($ch);
    }

    private function execute($ch): array
    {
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $status >= 400) {
            throw new RuntimeException('No se pudo conectar con OpenAI. Verifica OPENAI_API_KEY, permisos, facturación o modelo configurado.');
        }

        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function extractText(array $response): string
    {
        $parts = [];
        foreach ($response['output'] ?? [] as $output) {
            foreach ($output['content'] ?? [] as $content) {
                if (($content['type'] ?? '') === 'output_text') {
                    $parts[] = $content['text'] ?? '';
                }
            }
        }
        return trim(implode("\n", $parts));
    }
}
