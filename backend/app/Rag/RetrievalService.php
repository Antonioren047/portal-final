<?php

class RetrievalService
{
    public function search(string $question, array $user, int $limit = 6): array
    {
        if ($this->mentionsUnauthorizedFile($question, $user)) {
            return [];
        }

        $terms = $this->terms($question);
        if (!$terms) {
            return [];
        }

        [$accessSql, $accessParams] = $this->accessScope($user);
        if ($accessSql === '1 = 0') {
            return [];
        }

        $asksExpired = preg_match('/\b(vencid|caducad|histor|anterior|expirad)\w*/iu', $question) === 1;
        $params = [':limit' => $limit] + $accessParams;
        $matches = [];
        $rankParts = [];

        foreach ($terms as $index => $term) {
            $key = ':term_' . $index;
            $params[$key] = '%' . $this->lower($term) . '%';
            $matches[] = "(lower(c.content) LIKE {$key} OR lower(f.display_name) LIKE {$key} OR lower(f.original_name) LIKE {$key})";
            $rankParts[] = "(CASE WHEN lower(c.content) LIKE {$key} THEN 2 ELSE 0 END + CASE WHEN lower(f.display_name) LIKE {$key} OR lower(f.original_name) LIKE {$key} THEN 1 ELSE 0 END)";
        }

        $expirySql = $asksExpired ? '1 = 1' : "c.policy_status <> 'vencida'";
        $rankSql = implode(' + ', $rankParts);
        $matchSql = implode(' OR ', $matches);

        $stmt = Connection::get()->prepare(
            "SELECT c.id AS chunk_id, c.file_id, c.file_version_id, c.page_number, c.chunk_index, c.content,
                    c.policy_status, c.policy_expiration_date, f.display_name, f.original_name,
                    fv.version_number, g.name AS group_name, ({$rankSql}) AS rank_score
             FROM file_chunks c
             JOIN files f ON f.id = c.file_id
             JOIN file_versions fv ON fv.id = c.file_version_id
             JOIN groups g ON g.id = c.group_id
             WHERE c.active = true
               AND f.deleted_at IS NULL
               AND f.active = true
               AND f.status = 'indexed'
               AND f.current_version_id = c.file_version_id
               AND {$expirySql}
               AND {$accessSql}
               AND ({$matchSql})
             ORDER BY rank_score DESC,
                      CASE c.policy_status
                        WHEN 'vigente' THEN 1
                        WHEN 'sin_caducidad' THEN 2
                        WHEN 'por_vencer' THEN 3
                        ELSE 4
                      END,
                      c.created_at DESC
             LIMIT :limit"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, $key === ':limit' ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->execute();

        return array_map(function (array $row): array {
            $row['file_name'] = $row['display_name'] ?: $row['original_name'];
            return $row;
        }, $stmt->fetchAll());
    }

    private function accessScope(array $user): array
    {
        if (($user['global_role'] ?? '') === 'superuser') {
            return ['1 = 1', []];
        }

        return [
            "(
                EXISTS (
                    SELECT 1
                    FROM user_groups ug
                    JOIN groups gg ON gg.id = ug.group_id
                    WHERE ug.user_id = :access_user_id
                      AND ug.group_id = c.group_id
                      AND ug.role = 'admin'
                      AND gg.deleted_at IS NULL
                      AND gg.active = true
                )
                OR EXISTS (
                    SELECT 1
                    FROM user_file_permissions ufp
                    WHERE ufp.user_id = :access_user_id
                      AND ufp.file_id = f.id
                )
            )",
            [':access_user_id' => (int) $user['id']],
        ];
    }

    private function mentionsUnauthorizedFile(string $question, array $user): bool
    {
        if (($user['global_role'] ?? '') === 'superuser') {
            return false;
        }

        $questionText = $this->normalizeTitle($question);
        if ($questionText === '') {
            return false;
        }

        $stmt = Connection::get()->prepare(
            "SELECT f.display_name, f.original_name
             FROM files f
             WHERE f.deleted_at IS NULL
               AND f.active = true
               AND NOT (
                    EXISTS (
                        SELECT 1
                        FROM user_groups ug
                        JOIN groups g ON g.id = ug.group_id
                        WHERE ug.user_id = :user_id
                          AND ug.group_id = f.group_id
                          AND ug.role = 'admin'
                          AND g.deleted_at IS NULL
                          AND g.active = true
                    )
                    OR EXISTS (
                        SELECT 1
                        FROM user_file_permissions ufp
                        WHERE ufp.user_id = :user_id
                          AND ufp.file_id = f.id
                    )
               )"
        );
        $stmt->execute([':user_id' => (int) $user['id']]);

        foreach ($stmt->fetchAll() as $file) {
            foreach ([$file['display_name'] ?? '', $file['original_name'] ?? ''] as $name) {
                $title = $this->normalizeTitle((string) $name);
                if (!$this->isSpecificTitle($title)) {
                    continue;
                }
                if (str_contains($questionText, $title)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function normalizeTitle(string $value): string
    {
        $value = preg_replace('/\.[a-z0-9]{2,5}$/i', '', trim($value)) ?? $value;
        $value = $this->lower($value);
        if (function_exists('iconv')) {
            $folded = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
            if ($folded !== false) {
                $value = $folded;
            }
        }
        $value = preg_replace('/[^a-z0-9]+/i', ' ', $value) ?? $value;
        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
    }

    private function isSpecificTitle(string $title): bool
    {
        if ($title === '') {
            return false;
        }

        $words = preg_split('/\s+/', $title) ?: [];
        return strlen($title) >= 12 || count($words) >= 3;
    }

    private function terms(string $question): array
    {
        $question = $this->lower($question);
        preg_match_all('/[\p{L}\p{N}]{3,}/u', $question, $matches);
        $stop = ['para', 'como', 'cual', 'cuales', 'donde', 'cuando', 'sobre', 'entre', 'esta', 'este', 'estos', 'estas', 'tiene', 'tienen', 'documento', 'archivo', 'archivos'];
        $terms = array_values(array_unique(array_filter($matches[0] ?? [], fn ($term) => !in_array($term, $stop, true))));
        return array_slice($terms, 0, 8);
    }

    private function lower(string $value): string
    {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }
}
