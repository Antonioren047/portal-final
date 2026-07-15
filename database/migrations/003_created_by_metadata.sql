ALTER TABLE users ADD COLUMN IF NOT EXISTS created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL;
ALTER TABLE groups ADD COLUMN IF NOT EXISTS created_by BIGINT NULL REFERENCES users(id) ON DELETE SET NULL;

UPDATE users
SET created_by = COALESCE(created_by, (SELECT id FROM users WHERE global_role = 'superuser' AND deleted_at IS NULL ORDER BY id LIMIT 1))
WHERE created_by IS NULL;

UPDATE groups
SET created_by = COALESCE(created_by, (SELECT id FROM users WHERE global_role = 'superuser' AND deleted_at IS NULL ORDER BY id LIMIT 1))
WHERE created_by IS NULL;

CREATE INDEX IF NOT EXISTS idx_users_created_by ON users(created_by);
CREATE INDEX IF NOT EXISTS idx_groups_created_by ON groups(created_by);
