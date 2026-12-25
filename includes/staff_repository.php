<?php
function spendabenStaffCategoryFromPosition(string $position): string {
    return preg_match('/^(KEPALA SEKOLAH|WAKIL KEPALA|KEPALA URUSAN|GURU|PEMBIMBING MULOK)/', $position)
        ? 'guru'
        : 'tenaga_kependidikan';
}

function spendabenEnsureStaffData(PDO $db): void {
    $db->exec(
        "CREATE TABLE IF NOT EXISTS school_staff (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            category ENUM('guru', 'tenaga_kependidikan') NOT NULL,
            name VARCHAR(180) NOT NULL,
            position VARCHAR(180) NOT NULL,
            detail VARCHAR(255) DEFAULT NULL,
            photo VARCHAR(500) NOT NULL,
            sort_order INT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_school_staff_category_order (category, sort_order, id)
        ) ENGINE=InnoDB"
    );
    $db->exec(
        'CREATE TABLE IF NOT EXISTS school_staff_migrations (
            migration_key VARCHAR(80) NOT NULL,
            applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (migration_key)
        ) ENGINE=InnoDB'
    );

    $checkMigration = $db->prepare('SELECT 1 FROM school_staff_migrations WHERE migration_key = ?');
    $checkMigration->execute(['legacy_staff_import_v1']);
    if ($checkMigration->fetchColumn()) {
        return;
    }

    $db->beginTransaction();
    try {
        $migration = $db->prepare('INSERT IGNORE INTO school_staff_migrations (migration_key) VALUES (?)');
        $migration->execute(['legacy_staff_import_v1']);
        if ($migration->rowCount() === 1) {
            $legacyStaff = require __DIR__ . '/staff.php';
            $insert = $db->prepare(
                'INSERT INTO school_staff (category, name, position, detail, photo, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $sortOrders = ['guru' => 0, 'tenaga_kependidikan' => 0];
            foreach ($legacyStaff as $staff) {
                $category = spendabenStaffCategoryFromPosition($staff['position']);
                $insert->execute([
                    $category,
                    $staff['name'],
                    $staff['position'],
                    $staff['detail'] === '' ? null : $staff['detail'],
                    $staff['photo'],
                    ++$sortOrders[$category]
                ]);
            }
        }
        $db->commit();
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $exception;
    }
}

function spendabenStaffRows(PDO $db): array {
    spendabenEnsureStaffData($db);
    return $db->query(
        "SELECT id, category, name, position, detail, photo, sort_order
         FROM school_staff
         ORDER BY FIELD(category, 'guru', 'tenaga_kependidikan'), sort_order, id"
    )->fetchAll();
}

function spendabenUploadStaffPhoto(array $file): string {
    $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE
        || ($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('Ukuran foto maksimal 5 MB.');
    }
    if ($uploadError !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new InvalidArgumentException('Pilih file foto yang valid untuk diunggah.');
    }

    $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $temporaryPath = $file['tmp_name'];
    $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
    if (!isset($allowedTypes[$mimeType]) || @getimagesize($temporaryPath) === false) {
        throw new InvalidArgumentException('Foto harus berupa gambar JPG, PNG, atau WebP.');
    }

    $uploadDirectory = __DIR__ . '/../uploads/staff';
    if (!is_dir($uploadDirectory) && !@mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
        throw new RuntimeException('Folder upload foto staf tidak dapat dibuat.');
    }

    $filename = 'staff-' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mimeType];
    if (!move_uploaded_file($temporaryPath, $uploadDirectory . '/' . $filename)) {
        throw new RuntimeException('Foto staf gagal dipindahkan ke folder upload.');
    }
    return 'uploads/staff/' . $filename;
}

function spendabenDeleteUnusedStaffPhoto(PDO $db, string $photoPath): void {
    if (!preg_match('~^uploads/staff/staff-[A-Za-z0-9._-]+\.(?:jpg|png|webp)$~i', $photoPath)) {
        return;
    }

    $statement = $db->prepare('SELECT COUNT(*) FROM school_staff WHERE photo = ?');
    $statement->execute([$photoPath]);
    if ((int)$statement->fetchColumn() === 0) {
        spendabenRemoveStaffPhotoFile($photoPath);
    }
}

function spendabenRemoveStaffPhotoFile(string $photoPath): void {
    if (preg_match('~^uploads/staff/staff-[A-Za-z0-9._-]+\.(?:jpg|png|webp)$~i', $photoPath)
        && is_file(__DIR__ . '/../' . $photoPath)
        && !unlink(__DIR__ . '/../' . $photoPath)) {
        error_log('Unable to remove unused staff photo: ' . $photoPath);
    }
}
