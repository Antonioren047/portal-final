ALTER TABLE files ADD COLUMN IF NOT EXISTS version_label VARCHAR(30) NOT NULL DEFAULT 'V1.0';
ALTER TABLE file_versions ADD COLUMN IF NOT EXISTS version_label VARCHAR(30) NOT NULL DEFAULT 'V1.0';

UPDATE files f
SET version_label = CONCAT('V', COALESCE(fv.version_number, 1), '.0')
FROM file_versions fv
WHERE fv.id = f.current_version_id
  AND (f.version_label IS NULL OR f.version_label = 'V1.0');

UPDATE file_versions
SET version_label = CONCAT('V', version_number, '.0')
WHERE version_label IS NULL OR version_label = 'V1.0';
