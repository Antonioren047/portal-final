<?php

class FileController
{
    private array $allowedMimeTypes = [
        'application/pdf' => 'pdf',
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
    ];

    public function index(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        if (!$this->canUseFilesModule($user)) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }

        [$where, $params] = $this->fileScope($user, 'f', true);
        $stmt = Connection::get()->prepare(
            "SELECT f.*, g.name AS group_name, fv.version_number, uploader.name AS created_by_name
             FROM files f
             JOIN groups g ON g.id = f.group_id
             LEFT JOIN users uploader ON uploader.id = f.uploaded_by
             LEFT JOIN file_versions fv ON fv.id = f.current_version_id
             WHERE {$where} AND f.deleted_at IS NULL
             ORDER BY f.created_at DESC"
        );
        $stmt->execute($params);
        Response::json(['files' => $stmt->fetchAll()]);
    }

    public function upload(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $groupId = (int) ($_POST['group_id'] ?? 0);
        if (!$this->canManageGroupFiles($user, $groupId)) {
            Response::json(['error' => 'No autorizado para subir archivos en este grupo'], 403);
            return;
        }

        if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            Response::json(['error' => 'Archivo no recibido'], 422);
            return;
        }

        $uploaded = $_FILES['file'];
        $maxBytes = (int) Env::get('MAX_UPLOAD_MB', '50') * 1024 * 1024;
        if ((int) $uploaded['size'] > $maxBytes) {
            Response::json(['error' => 'El archivo excede el tamaño máximo permitido'], 422);
            return;
        }

        $mime = $this->detectMime($uploaded['tmp_name']);
        if (!isset($this->allowedMimeTypes[$mime])) {
            Response::json(['error' => 'Tipo de archivo no permitido'], 422);
            return;
        }

        $pdo = Connection::get();
        $pdo->beginTransaction();
        try {
            $_POST['policy_owner'] = $user['name'];
            $versionLabel = $this->normalizeVersionLabel($_POST['version_label'] ?? $_POST['versionLabel'] ?? '');
            $policy = $this->policyFromInput($_POST, null, true);
            $displayName = trim($_POST['display_name'] ?? '') ?: $uploaded['name'];
            $description = trim($_POST['description'] ?? '');
            $this->assertNoDuplicateFile($groupId, $displayName, $uploaded['name']);
            $relativePath = $this->storeUploadedFile($uploaded['tmp_name'], $uploaded['name'], $mime, $groupId);

            $stmt = $pdo->prepare(
                'INSERT INTO files (group_id, uploaded_by, original_name, display_name, description, mime_type, storage_path,
                 version_label, policy_effective_date, policy_expiration_date, policy_status, policy_owner, policy_notes)
                 VALUES (:group_id, :uploaded_by, :original_name, :display_name, :description, :mime_type, :storage_path,
                 :version_label, :policy_effective_date, :policy_expiration_date, :policy_status, :policy_owner, :policy_notes)
                 RETURNING id'
            );
            $stmt->execute([
                ':group_id' => $groupId,
                ':uploaded_by' => $user['id'],
                ':original_name' => $uploaded['name'],
                ':display_name' => $displayName,
                ':description' => $description,
                ':mime_type' => $mime,
                ':storage_path' => $relativePath,
                ':version_label' => $versionLabel,
            ] + $policy);
            $fileId = (int) $stmt->fetchColumn();

            $versionId = $this->createVersion($pdo, $fileId, 1, $versionLabel, $relativePath, $uploaded['name'], (int) $user['id'], 'Carga inicial', $policy);
            $update = $pdo->prepare('UPDATE files SET current_version_id = :version_id WHERE id = :file_id');
            $update->execute([':version_id' => $versionId, ':file_id' => $fileId]);
            AuditService::log((int) $user['id'], 'upload_file', 'file', $fileId, ['group_id' => $groupId]);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Response::json(['error' => 'No se pudo guardar el archivo'], 500);
            return;
        }

        $processing = $this->processAfterSave($fileId, (int) $user['id']);
        Response::json(['id' => $fileId] + $processing, 201);
    }

    public function show(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $file = $this->findFile((int) $request->params['id'], $user);
        if (!$file) {
            Response::json(['error' => 'Archivo no encontrado'], 404);
            return;
        }
        Response::json(['file' => $file]);
    }

    public function update(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $id = (int) $request->params['id'];
        $file = $this->findFile($id, $user);
        if (!$file || !$this->canManageGroupFiles($user, (int) $file['group_id'])) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }

        $data = $request->json();
        $stmt = Connection::get()->prepare(
            'UPDATE files SET display_name = :display_name, description = :description, updated_at = now()
             WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->execute([
            ':id' => $id,
            ':display_name' => trim($data['displayName'] ?? $file['display_name']),
            ':description' => trim($data['description'] ?? ''),
        ]);
        AuditService::log((int) $user['id'], 'update_file', 'file', $id);
        Response::json(['ok' => true]);
    }

    public function replace(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $id = (int) $request->params['id'];
        $file = $this->findFile($id, $user);
        if (!$file || !$this->canManageGroupFiles($user, (int) $file['group_id'])) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }
        if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            Response::json(['error' => 'Archivo no recibido'], 422);
            return;
        }
        $uploaded = $_FILES['file'];
        $mime = $this->detectMime($uploaded['tmp_name']);
        if (!isset($this->allowedMimeTypes[$mime])) {
            Response::json(['error' => 'Tipo de archivo no permitido'], 422);
            return;
        }

        $pdo = Connection::get();
        $pdo->beginTransaction();
        try {
            $_POST['policy_owner'] = $user['name'];
            $versionLabel = $this->normalizeVersionLabel($_POST['version_label'] ?? $_POST['versionLabel'] ?? '');
            $this->assertVersionLabelAvailable($id, $versionLabel);
            $policy = $this->policyFromInput($_POST, $file, true);
            $relativePath = $this->storeUploadedFile($uploaded['tmp_name'], $uploaded['name'], $mime, (int) $file['group_id']);
            $nextVersion = $this->nextVersionNumber($id);
            $pdo->prepare('UPDATE file_versions SET is_active = false WHERE file_id = :file_id')->execute([':file_id' => $id]);
            $versionId = $this->createVersion($pdo, $id, $nextVersion, $versionLabel, $relativePath, $uploaded['name'], (int) $user['id'], trim($_POST['change_notes'] ?? ''), $policy);
            $stmt = $pdo->prepare(
                'UPDATE files SET original_name = :original_name, mime_type = :mime_type, storage_path = :storage_path,
                 current_version_id = :version_id, status = :status, updated_at = now(),
                 version_label = :version_label,
                 policy_effective_date = :policy_effective_date, policy_expiration_date = :policy_expiration_date,
                 policy_status = :policy_status
                 WHERE id = :id'
            );
            $stmt->execute([
                ':id' => $id,
                ':original_name' => $uploaded['name'],
                ':mime_type' => $mime,
                ':storage_path' => $relativePath,
                ':version_id' => $versionId,
                ':status' => 'pending',
                ':version_label' => $versionLabel,
                ':policy_effective_date' => $policy[':policy_effective_date'],
                ':policy_expiration_date' => $policy[':policy_expiration_date'],
                ':policy_status' => $policy[':policy_status'],
            ]);
            AuditService::log((int) $user['id'], 'replace_file', 'file', $id, ['version' => $nextVersion]);
            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            Response::json(['error' => 'No se pudo reemplazar el archivo'], 500);
            return;
        }

        $processing = $this->processAfterSave($id, (int) $user['id']);
        Response::json(['ok' => true, 'versionId' => $versionId] + $processing);
    }

    public function destroy(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $id = (int) $request->params['id'];
        $file = $this->findFile($id, $user);
        if (!$file || !$this->canManageGroupFiles($user, (int) $file['group_id'])) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }
        $stmt = Connection::get()->prepare("UPDATE files SET status = 'deleted', active = false, deleted_at = now(), updated_at = now() WHERE id = :id");
        $stmt->execute([':id' => $id]);
        AuditService::log((int) $user['id'], 'delete_file', 'file', $id);
        Response::json(['ok' => true]);
    }

    public function versions(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $id = (int) $request->params['id'];
        $file = $this->findFile($id, $user);
        if (!$file) {
            Response::json(['error' => 'Archivo no encontrado'], 404);
            return;
        }
        if (!$this->canManageGroupFiles($user, (int) $file['group_id'])) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }
        $stmt = Connection::get()->prepare('SELECT * FROM file_versions WHERE file_id = :file_id ORDER BY version_number DESC');
        $stmt->execute([':file_id' => $id]);
        Response::json(['versions' => $stmt->fetchAll()]);
    }

    public function versionDetail(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $fileId = (int) $request->params['id'];
        $file = $this->findFile($fileId, $user);
        if (!$file) {
            Response::json(['error' => 'Archivo no encontrado'], 404);
            return;
        }
        if (!$this->canManageGroupFiles($user, (int) $file['group_id'])) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }
        $stmt = Connection::get()->prepare('SELECT * FROM file_versions WHERE id = :id AND file_id = :file_id');
        $stmt->execute([':id' => (int) $request->params['versionId'], ':file_id' => $fileId]);
        $version = $stmt->fetch();
        if (!$version) {
            Response::json(['error' => 'Versión no encontrada'], 404);
            return;
        }
        Response::json(['version' => $version]);
    }

    public function activateVersion(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $fileId = (int) $request->params['id'];
        $versionId = (int) $request->params['versionId'];
        $file = $this->findFile($fileId, $user);
        if (!$file || !$this->canManageGroupFiles($user, (int) $file['group_id'])) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }
        $pdo = Connection::get();
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE file_versions SET is_active = false WHERE file_id = :file_id')->execute([':file_id' => $fileId]);
        $stmt = $pdo->prepare('UPDATE file_versions SET is_active = true WHERE id = :id AND file_id = :file_id RETURNING storage_path, original_name, version_label, policy_effective_date, policy_expiration_date, policy_status');
        $stmt->execute([':id' => $versionId, ':file_id' => $fileId]);
        $version = $stmt->fetch();
        if (!$version) {
            $pdo->rollBack();
            Response::json(['error' => 'Versión no encontrada'], 404);
            return;
        }
        $pdo->prepare('UPDATE files SET current_version_id = :version_id, storage_path = :storage_path, original_name = :original_name, version_label = :version_label, policy_effective_date = :effective, policy_expiration_date = :expiration, policy_status = :status, updated_at = now() WHERE id = :file_id')
            ->execute([':version_id' => $versionId, ':storage_path' => $version['storage_path'], ':original_name' => $version['original_name'], ':version_label' => $version['version_label'], ':effective' => $version['policy_effective_date'], ':expiration' => $version['policy_expiration_date'], ':status' => $version['policy_status'], ':file_id' => $fileId]);
        AuditService::log((int) $user['id'], 'activate_file_version', 'file', $fileId, ['version_id' => $versionId]);
        $pdo->commit();
        Response::json(['ok' => true]);
    }

    public function updatePolicy(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $id = (int) $request->params['id'];
        $file = $this->findFile($id, $user);
        if (!$file || !$this->canManageGroupFiles($user, (int) $file['group_id'])) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }
        $data = $request->json();
        $data['policyOwner'] = $user['name'];
        $policy = $this->policyFromInput($data);
        $stmt = Connection::get()->prepare(
            'UPDATE files SET policy_effective_date = :policy_effective_date, policy_expiration_date = :policy_expiration_date,
             policy_status = :policy_status, policy_owner = :policy_owner, policy_notes = :policy_notes, updated_at = now()
             WHERE id = :id'
        );
        $stmt->execute([':id' => $id] + $policy);
        AuditService::log((int) $user['id'], 'update_file_policy', 'file', $id);
        Response::json(['ok' => true]);
    }

    public function preview(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $file = $this->findFile((int) $request->params['id'], $user);
        if (!$file) {
            Response::json(['error' => 'Archivo no encontrado'], 404);
            return;
        }
        $path = $this->storageRoot() . '/' . $file['storage_path'];
        if (!is_file($path)) {
            Response::json(['error' => 'Archivo físico no encontrado'], 404);
            return;
        }
        header('Content-Type: ' . $file['mime_type']);
        header('Content-Disposition: inline; filename="' . basename($file['original_name']) . '"');
        readfile($path);
    }

    public function processStub(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $id = (int) $request->params['id'];
        $file = $this->findFile($id, $user);
        if (!$file || !$this->canManageGroupFiles($user, (int) $file['group_id'])) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }

        try {
            (new IngestService())->process($id, (int) $user['id']);
            Response::json(['ok' => true, 'message' => 'Archivo procesado']);
        } catch (Throwable $exception) {
            Response::json(['error' => $exception->getMessage()], 422);
        }
    }

    public function chunksStub(Request $request): void
    {
        $user = AuthMiddleware::user($request);
        $id = (int) $request->params['id'];
        $file = $this->findFile($id, $user);
        if (!$file) {
            Response::json(['error' => 'Archivo no encontrado'], 404);
            return;
        }
        if (!$this->canManageGroupFiles($user, (int) $file['group_id'])) {
            Response::json(['error' => 'No autorizado'], 403);
            return;
        }

        $stmt = Connection::get()->prepare(
            'SELECT id, file_id, file_version_id, page_number, chunk_index, content, metadata_json,
                    policy_status, policy_expiration_date, active, created_at
             FROM file_chunks
             WHERE file_id = :file_id
             ORDER BY active DESC, chunk_index ASC'
        );
        $stmt->execute([':file_id' => $id]);
        Response::json(['chunks' => $stmt->fetchAll()]);
    }

    private function processAfterSave(int $fileId, int $userId): array
    {
        try {
            (new IngestService())->process($fileId, $userId);
            return [
                'processed' => true,
                'processingMessage' => 'Archivo procesado y chunks generados.',
            ];
        } catch (Throwable $exception) {
            return [
                'processed' => false,
                'processingError' => $exception->getMessage(),
            ];
        }
    }

    private function findFile(int $id, array $user): ?array
    {
        [$where, $params] = $this->fileScope($user, 'f');
        $params[':id'] = $id;
        $stmt = Connection::get()->prepare("SELECT f.* FROM files f WHERE f.id = :id AND {$where} AND f.deleted_at IS NULL AND f.active = true");
        $stmt->execute($params);
        $file = $stmt->fetch();
        return $file ?: null;
    }

    private function findAnyFile(int $id): ?array
    {
        $stmt = Connection::get()->prepare('SELECT * FROM files WHERE id = :id AND deleted_at IS NULL AND active = true');
        $stmt->execute([':id' => $id]);
        $file = $stmt->fetch();
        return $file ?: null;
    }

    private function fileScope(array $user, string $alias, bool $manageOnly = false): array
    {
        if ($user['global_role'] === 'superuser') {
            return ["{$alias}.deleted_at IS NULL", []];
        }
        if (!$manageOnly) {
            return [$this->readScopeSql($alias), [':scope_user_id' => (int) $user['id']]];
        }

        $stmt = Connection::get()->prepare(
            "SELECT ug.group_id
             FROM user_groups ug
             JOIN groups g ON g.id = ug.group_id
             WHERE ug.user_id = :user_id
               AND g.deleted_at IS NULL
              AND g.active = true
              AND ug.role = 'admin'"
        );
        $stmt->execute([':user_id' => $user['id']]);
        $ids = array_map('intval', array_column($stmt->fetchAll(), 'group_id'));
        if (!$ids) {
            return ['1 = 0', []];
        }
        $params = [];
        $placeholders = [];
        foreach ($ids as $index => $id) {
            $key = ":group_{$index}";
            $params[$key] = $id;
            $placeholders[] = $key;
        }
        return ["{$alias}.group_id IN (" . implode(',', $placeholders) . ")", $params];
    }

    private function readScopeSql(string $alias): string
    {
        return "(
            EXISTS (
                SELECT 1
                FROM user_groups ug
                JOIN groups g ON g.id = ug.group_id
                WHERE ug.user_id = :scope_user_id
                  AND ug.group_id = {$alias}.group_id
                  AND ug.role = 'admin'
                  AND g.deleted_at IS NULL
                  AND g.active = true
            )
            OR EXISTS (
                SELECT 1
                FROM user_file_permissions ufp
                WHERE ufp.user_id = :scope_user_id
                  AND ufp.file_id = {$alias}.id
            )
        )";
    }

    private function canUseFilesModule(array $user): bool
    {
        if ($user['global_role'] === 'superuser') {
            return true;
        }

        $stmt = Connection::get()->prepare(
            "SELECT COUNT(*)
             FROM user_groups ug
             JOIN groups g ON g.id = ug.group_id
             WHERE ug.user_id = :user_id
               AND ug.role = 'admin'
               AND g.deleted_at IS NULL
               AND g.active = true"
        );
        $stmt->execute([':user_id' => $user['id']]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function canManageGroupFiles(array $user, int $groupId): bool
    {
        if ($user['global_role'] === 'superuser') {
            return true;
        }
        $stmt = Connection::get()->prepare(
            "SELECT COUNT(*)
             FROM user_groups ug
             JOIN groups g ON g.id = ug.group_id
             WHERE ug.user_id = :user_id
               AND ug.group_id = :group_id
               AND ug.role = 'admin'
               AND g.deleted_at IS NULL
               AND g.active = true"
        );
        $stmt->execute([':user_id' => $user['id'], ':group_id' => $groupId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function createVersion(PDO $pdo, int $fileId, int $versionNumber, string $versionLabel, string $path, string $originalName, int $userId, string $notes, array $policy): int
    {
        $stmt = $pdo->prepare(
            'INSERT INTO file_versions (file_id, version_number, version_label, storage_path, original_name, uploaded_by, change_notes,
             policy_effective_date, policy_expiration_date, policy_status, is_active)
             VALUES (:file_id, :version_number, :version_label, :storage_path, :original_name, :uploaded_by, :change_notes,
             :policy_effective_date, :policy_expiration_date, :policy_status, true)
             RETURNING id'
        );
        $stmt->execute([
            ':file_id' => $fileId,
            ':version_number' => $versionNumber,
            ':version_label' => $versionLabel,
            ':storage_path' => $path,
            ':original_name' => $originalName,
            ':uploaded_by' => $userId,
            ':change_notes' => $notes,
            ':policy_effective_date' => $policy[':policy_effective_date'],
            ':policy_expiration_date' => $policy[':policy_expiration_date'],
            ':policy_status' => $policy[':policy_status'],
        ]);
        return (int) $stmt->fetchColumn();
    }

    private function normalizeVersionLabel(string $version): string
    {
        $version = strtoupper(trim($version));
        if (!preg_match('/^V\d+\.\d+$/', $version)) {
            Response::json(['error' => 'La version es obligatoria y debe tener formato Vx.x, por ejemplo V1.0'], 422);
            exit;
        }

        return $version;
    }

    private function assertVersionLabelAvailable(int $fileId, string $versionLabel): void
    {
        $stmt = Connection::get()->prepare('SELECT COUNT(*) FROM file_versions WHERE file_id = :file_id AND upper(version_label) = :version_label');
        $stmt->execute([':file_id' => $fileId, ':version_label' => $versionLabel]);
        if ((int) $stmt->fetchColumn() > 0) {
            Response::json(['error' => 'Ya existe una version con esa clave para este archivo'], 409);
            exit;
        }
    }

    private function assertNoDuplicateFile(int $groupId, string $displayName, string $originalName): void
    {
        $stmt = Connection::get()->prepare(
            'SELECT COUNT(*)
             FROM files
             WHERE group_id = :group_id
               AND deleted_at IS NULL
               AND (
                    lower(display_name) = lower(:display_name)
                    OR lower(original_name) = lower(:original_name)
               )'
        );
        $stmt->execute([
            ':group_id' => $groupId,
            ':display_name' => $displayName,
            ':original_name' => $originalName,
        ]);

        if ((int) $stmt->fetchColumn() > 0) {
            Response::json(['error' => 'Ya existe un archivo con ese nombre en el grupo seleccionado'], 409);
            exit;
        }
    }

    private function nextVersionNumber(int $fileId): int
    {
        $stmt = Connection::get()->prepare('SELECT COALESCE(MAX(version_number), 0) + 1 FROM file_versions WHERE file_id = :file_id');
        $stmt->execute([':file_id' => $fileId]);
        return (int) $stmt->fetchColumn();
    }

    private function policyFromInput(array $input, ?array $fallback = null, bool $required = false): array
    {
        $expiration = trim((string) ($input['policy_expiration_date'] ?? $input['policyExpirationDate'] ?? $fallback['policy_expiration_date'] ?? ''));
        $effective = trim((string) ($input['policy_effective_date'] ?? $input['policyEffectiveDate'] ?? $fallback['policy_effective_date'] ?? ''));
        $noExpiration = $this->truthy($input['no_expiration'] ?? $input['noExpiration'] ?? false);
        if ($noExpiration) {
            $expiration = '';
        }

        if ($required && $effective === '') {
            Response::json(['error' => 'La fecha de validacion es obligatoria'], 422);
            exit;
        }

        if ($required && !$noExpiration && $expiration === '') {
            Response::json(['error' => 'Indica fecha de vencimiento o marca sin caducidad'], 422);
            exit;
        }

        $this->assertValidDate($effective, 'La fecha de validacion no es valida');
        if ($expiration !== '') {
            $this->assertValidDate($expiration, 'La fecha de vencimiento no es valida');
            $today = new DateTimeImmutable('today');
            if (new DateTimeImmutable($expiration) < $today) {
                Response::json(['error' => 'No se permiten documentos vencidos'], 422);
                exit;
            }
        }

        $status = $this->calculatePolicyStatus($expiration);
        return [
            ':policy_effective_date' => $effective ?: null,
            ':policy_expiration_date' => $expiration ?: null,
            ':policy_status' => $status,
            ':policy_owner' => trim((string) ($input['policy_owner'] ?? $input['policyOwner'] ?? $fallback['policy_owner'] ?? '')) ?: null,
            ':policy_notes' => trim((string) ($input['policy_notes'] ?? $input['policyNotes'] ?? $fallback['policy_notes'] ?? '')) ?: null,
        ];
    }

    private function assertValidDate(?string $date, string $message): void
    {
        if (!$date) {
            return;
        }

        $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $date);
        if (!$parsed || $parsed->format('Y-m-d') !== $date) {
            Response::json(['error' => $message], 422);
            exit;
        }
    }

    private function truthy(mixed $value): bool
    {
        return in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true);
    }

    private function calculatePolicyStatus(string $expiration): string
    {
        if ($expiration === '') {
            return 'sin_caducidad';
        }
        $today = new DateTimeImmutable('today');
        $expires = new DateTimeImmutable($expiration);
        if ($expires < $today) {
            return 'vencida';
        }
        $warning = (int) Env::get('POLICY_EXPIRATION_WARNING_DAYS', '30');
        return $expires <= $today->modify("+{$warning} days") ? 'por_vencer' : 'vigente';
    }

    private function storeUploadedFile(string $tmpPath, string $originalName, string $mime, int $groupId): string
    {
        $extension = $this->allowedMimeTypes[$mime];
        $relativeDir = 'uploads/group_' . $groupId . '/' . date('Y/m');
        $absoluteDir = $this->storageRoot() . '/' . $relativeDir;
        if (!is_dir($absoluteDir)) {
            mkdir($absoluteDir, 0775, true);
        }
        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $absolutePath = $absoluteDir . '/' . $name;
        if (!move_uploaded_file($tmpPath, $absolutePath)) {
            if (!rename($tmpPath, $absolutePath)) {
                throw new RuntimeException('No se pudo mover el archivo');
            }
        }
        return $relativeDir . '/' . $name;
    }

    private function detectMime(string $path): string
    {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        return $finfo->file($path) ?: '';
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
