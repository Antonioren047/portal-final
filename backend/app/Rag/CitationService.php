<?php

class CitationService
{
    public function references(array $chunks): array
    {
        $references = [];
        foreach ($chunks as $chunk) {
            $key = (int) $chunk['file_id'] . ':' . (int) $chunk['file_version_id'];
            $page = $chunk['page_number'] !== null ? (int) $chunk['page_number'] : null;

            if (isset($references[$key])) {
                if ($page !== null) {
                    $references[$key]['pages'][] = $page;
                    $references[$key]['pages'] = array_values(array_unique($references[$key]['pages']));
                    sort($references[$key]['pages']);
                    $references[$key]['pageRange'] = $this->pageRange($references[$key]['pages']);
                }
                $references[$key]['snippet'] = $this->mergeSnippet($references[$key]['snippet'], $chunk['content']);
                continue;
            }

            $pages = $page !== null ? [$page] : [];
            $references[$key] = [
                'fileId' => (int) $chunk['file_id'],
                'fileVersionId' => (int) $chunk['file_version_id'],
                'fileName' => $chunk['file_name'],
                'versionNumber' => (int) $chunk['version_number'],
                'pageNumber' => $page,
                'pages' => $pages,
                'pageRange' => $this->pageRange($pages),
                'chunkId' => (int) $chunk['chunk_id'],
                'snippet' => $this->snippet($chunk['content']),
                'policyStatus' => $chunk['policy_status'],
                'policyExpirationDate' => $chunk['policy_expiration_date'],
                'previewUrl' => '/files/' . $chunk['file_id'] . '/preview',
            ];
        }

        return array_values($references);
    }

    private function pageRange(array $pages): ?string
    {
        $pages = array_values(array_unique(array_filter($pages, fn ($page) => $page !== null)));
        sort($pages);
        if (!$pages) {
            return null;
        }
        if (count($pages) === 1) {
            return (string) $pages[0];
        }

        $ranges = [];
        $start = $pages[0];
        $previous = $pages[0];
        for ($i = 1; $i < count($pages); $i++) {
            if ($pages[$i] === $previous + 1) {
                $previous = $pages[$i];
                continue;
            }
            $ranges[] = $start === $previous ? (string) $start : "{$start}-{$previous}";
            $start = $previous = $pages[$i];
        }
        $ranges[] = $start === $previous ? (string) $start : "{$start}-{$previous}";
        return implode(', ', $ranges);
    }

    private function mergeSnippet(string $current, string $next): string
    {
        $next = $this->snippet($next);
        if ($next === '' || str_contains($current, $next)) {
            return $current;
        }

        return $this->snippet($current . ' ' . $next);
    }

    private function snippet(string $content): string
    {
        $content = trim(preg_replace('/\s+/', ' ', $content) ?? $content);
        if (function_exists('mb_strlen') && mb_strlen($content, 'UTF-8') > 260) {
            return mb_substr($content, 0, 260, 'UTF-8') . '...';
        }

        return strlen($content) > 260 ? substr($content, 0, 260) . '...' : $content;
    }
}
