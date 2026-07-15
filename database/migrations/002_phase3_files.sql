CREATE TABLE IF NOT EXISTS files (
    id BIGSERIAL PRIMARY KEY,
    group_id BIGINT NOT NULL REFERENCES groups(id),
    uploaded_by BIGINT NOT NULL REFERENCES users(id),
    original_name VARCHAR(255) NOT NULL,
    display_name VARCHAR(255) NOT NULL,
    description TEXT NULL,
    mime_type VARCHAR(120) NOT NULL,
    storage_path TEXT NOT NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'processing', 'indexed', 'error', 'deleted')),
    openai_file_id VARCHAR(255) NULL,
    vector_store_id VARCHAR(255) NULL,
    current_version_id BIGINT NULL,
    policy_effective_date DATE NULL,
    policy_expiration_date DATE NULL,
    policy_status VARCHAR(30) NOT NULL DEFAULT 'sin_caducidad' CHECK (policy_status IN ('vigente', 'por_vencer', 'vencida', 'sin_caducidad')),
    policy_owner VARCHAR(190) NULL,
    policy_notes TEXT NULL,
    active BOOLEAN NOT NULL DEFAULT true,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    deleted_at TIMESTAMPTZ NULL
);

CREATE TABLE IF NOT EXISTS file_versions (
    id BIGSERIAL PRIMARY KEY,
    file_id BIGINT NOT NULL REFERENCES files(id) ON DELETE CASCADE,
    version_number INTEGER NOT NULL,
    storage_path TEXT NOT NULL,
    original_name VARCHAR(255) NOT NULL,
    uploaded_by BIGINT NOT NULL REFERENCES users(id),
    change_notes TEXT NULL,
    policy_effective_date DATE NULL,
    policy_expiration_date DATE NULL,
    policy_status VARCHAR(30) NOT NULL DEFAULT 'sin_caducidad',
    openai_file_id VARCHAR(255) NULL,
    vector_store_id VARCHAR(255) NULL,
    status VARCHAR(30) NOT NULL DEFAULT 'pending',
    is_active BOOLEAN NOT NULL DEFAULT true,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (file_id, version_number)
);

ALTER TABLE files
    ADD CONSTRAINT files_current_version_fk
    FOREIGN KEY (current_version_id) REFERENCES file_versions(id) DEFERRABLE INITIALLY DEFERRED;

CREATE INDEX IF NOT EXISTS idx_files_group_id ON files(group_id);
CREATE INDEX IF NOT EXISTS idx_files_status ON files(status);
CREATE INDEX IF NOT EXISTS idx_file_versions_file_id ON file_versions(file_id);
