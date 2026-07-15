<?php

class ChunkService
{
    public function splitPages(array $pages, int $maxChars = 1800): array
    {
        $chunks = [];
        foreach ($pages as $page) {
            $content = $this->normalizeText((string) ($page['content'] ?? ''));
            if ($content === '') {
                continue;
            }
            $parts = $this->splitText($content, $maxChars);
            foreach ($parts as $part) {
                $part = $this->normalizeText($part);
                if ($part === '') {
                    continue;
                }
                $chunks[] = [
                    'page' => $page['page'] ?? null,
                    'content' => $part,
                    'source' => $page['source'] ?? 'unknown',
                ];
            }
        }
        return $chunks;
    }

    private function splitText(string $text, int $maxChars): array
    {
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            $parts = [];
            $length = mb_strlen($text, 'UTF-8');
            for ($offset = 0; $offset < $length; $offset += $maxChars) {
                $parts[] = mb_substr($text, $offset, $maxChars, 'UTF-8');
            }
            return $parts;
        }

        return str_split($text, $maxChars);
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace("\0", ' ', $text);
        if (function_exists('mb_check_encoding') && !mb_check_encoding($text, 'UTF-8')) {
            $converted = @mb_convert_encoding($text, 'UTF-8', 'UTF-8, Windows-1252, ISO-8859-1');
            if (is_string($converted) && mb_check_encoding($converted, 'UTF-8')) {
                $text = $converted;
            }
        }

        $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
        if (is_string($clean)) {
            $text = $clean;
        }

        $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', ' ', $text) ?? $text;
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        return trim($text);
    }
}
