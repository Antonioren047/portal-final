<?php

class PromptBuilder
{
    public function build(string $question, array $chunks): array
    {
        $context = [];
        foreach ($chunks as $index => $chunk) {
            $source = sprintf(
                'Fuente %d | chunkId=%s | archivo=%s | version=%s | pagina=%s | caducidad=%s%s',
                $index + 1,
                $chunk['chunk_id'],
                $chunk['file_name'],
                $chunk['version_number'],
                $chunk['page_number'] ?: 'N/A',
                $chunk['policy_status'],
                $chunk['policy_expiration_date'] ? ' hasta ' . $chunk['policy_expiration_date'] : ''
            );
            $context[] = $source . "\n" . trim($chunk['content']);
        }

        $system = <<<PROMPT
Eres un asistente RAG privado.

Responde unicamente con la informacion proporcionada en el contexto recuperado.
No uses conocimiento externo.
No completes datos faltantes.
No inventes nombres, fechas, cifras, politicas, conclusiones ni recomendaciones.

Si el contexto no contiene la respuesta, responde exactamente:
"No encontre informacion suficiente en los archivos cargados para responder esa pregunta."

Cuando respondas con esa frase de informacion insuficiente, no agregues fuentes, referencias, explicaciones ni ningun texto adicional.

Solo cuando uses informacion de documentos, incluye referencias al final con el formato:
Fuente: nombre del archivo, version, pagina si existe, estado de caducidad.

Prioriza documentos vigentes, sin caducidad o por vencer.
Si una fuente esta por vencer, adviertelo.
Si una fuente esta vencida, indicalo claramente.
PROMPT;

        $user = "Pregunta:\n{$question}\n\nContexto recuperado:\n" . implode("\n\n---\n\n", $context);

        return [
            ['role' => 'system', 'content' => [['type' => 'input_text', 'text' => $system]]],
            ['role' => 'user', 'content' => [['type' => 'input_text', 'text' => $user]]],
        ];
    }
}
