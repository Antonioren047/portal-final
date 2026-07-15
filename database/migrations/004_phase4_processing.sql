ALTER TABLE files ADD COLUMN IF NOT EXISTS processing_error TEXT NULL;
ALTER TABLE file_versions ADD COLUMN IF NOT EXISTS processing_error TEXT NULL;

CREATE TABLE IF NOT EXISTS file_chunks (
    id BIGSERIAL PRIMARY KEY,
    file_id BIGINT NOT NULL REFERENCES files(id) ON DELETE CASCADE,
    file_version_id BIGINT NOT NULL REFERENCES file_versions(id) ON DELETE CASCADE,
    group_id BIGINT NOT NULL REFERENCES groups(id),
    page_number INTEGER NULL,
    chunk_index INTEGER NOT NULL,
    content TEXT NOT NULL,
    metadata_json JSONB NOT NULL DEFAULT '{}'::jsonb,
    vector_reference VARCHAR(255) NULL,
    policy_status VARCHAR(30) NOT NULL DEFAULT 'sin_caducidad',
    policy_effective_date DATE NULL,
    policy_expiration_date DATE NULL,
    active BOOLEAN NOT NULL DEFAULT true,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS idx_file_chunks_file_id ON file_chunks(file_id);
CREATE INDEX IF NOT EXISTS idx_file_chunks_version_id ON file_chunks(file_version_id);
CREATE INDEX IF NOT EXISTS idx_file_chunks_group_id ON file_chunks(group_id);
CREATE INDEX IF NOT EXISTS idx_file_chunks_active ON file_chunks(active);
