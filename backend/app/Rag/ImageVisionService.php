<?php

class ImageVisionService
{
    public function extract(string $path): string
    {
        $prompt = 'Extrae de esta imagen únicamente información visible. Incluye texto visible, descripción objetiva, tablas, diagramas, fechas, nombres y folios. Si algo no es legible, marca "ilegible". No inventes información.';
        return (new OpenAIClient())->visionExtract($path, $prompt);
    }
}
