<?php

class AnswerService
{
    public const FALLBACK = 'No encontre informacion suficiente en los archivos cargados para responder esa pregunta.';

    public function answer(string $question, array $chunks): string
    {
        if (!$chunks) {
            return self::FALLBACK;
        }

        $input = (new PromptBuilder())->build($question, $chunks);
        $answer = trim((new OpenAIClient())->textResponse($input));

        if ($answer === '' || self::isFallback($answer)) {
            return self::FALLBACK;
        }

        return $answer;
    }

    public static function isFallback(string $answer): bool
    {
        return str_starts_with(self::normalize($answer), self::normalize(self::FALLBACK));
    }

    private static function normalize(string $value): string
    {
        $value = trim($value);
        $value = trim($value, "\"'“”‘’ \t\n\r\0\x0B.");
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }
}
