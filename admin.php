<?php
if (!defined('SPENDABEN_ADMIN_ENTRY') || !defined('SPENDABEN_ADMIN_URL')) {
    http_response_code(404);
    exit;
}

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/staff_repository.php';
$db = spendabenDb();

$adminConfigFile = __DIR__ . '/admin_config.json';
$heroConfigFile = __DIR__ . '/hero_config.json';
$logoConfigFile = __DIR__ . '/logo_config.json';
$message = '';
$messageType = 'info';
$csrfToken = $_SESSION['admin_csrf'] ?? '';
if ($csrfToken === '') {
    $csrfToken = bin2hex(random_bytes(32));
    $_SESSION['admin_csrf'] = $csrfToken;
}
$submittedCsrfToken = is_string($_POST['csrf_token'] ?? null) ? $_POST['csrf_token'] : '';

function createContentSlug($value) {
    $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    $source = $transliterated === false ? $value : $transliterated;
    return trim(strtolower(preg_replace('/[^a-z0-9]+/i', '-', $source)), '-');
}

function redirectAfterAdminSave($message, $anchor = 'panel-programs') {
    $_SESSION['admin_notice'] = ['message' => $message, 'type' => 'success'];
    header('Location: ' . SPENDABEN_ADMIN_URL . '#' . $anchor);
    exit;
}

if (isset($_SESSION['admin_notice'])) {
    $message = $_SESSION['admin_notice']['message'];
    $messageType = $_SESSION['admin_notice']['type'];
    unset($_SESSION['admin_notice']);
}

$adminConfig = is_readable($adminConfigFile)
    ? json_decode(file_get_contents($adminConfigFile), true)
    : [];
$adminUser = $db->query('SELECT id, username, password_hash FROM admin_users ORDER BY id LIMIT 1')->fetch();
if (!$adminUser && !empty($adminConfig['password_hash'])) {
    $statement = $db->prepare('INSERT INTO admin_users (username, password_hash) VALUES (?, ?)');
    $statement->execute(['admin', $adminConfig['password_hash']]);
    $adminUser = [
        'id' => (int)$db->lastInsertId(),
        'username' => 'admin',
        'password_hash' => $adminConfig['password_hash']
    ];
}
$needsSetup = !$adminUser;

if (isset($_POST['logout'])) {
    if (hash_equals($csrfToken, $submittedCsrfToken)) {
        session_destroy();
        header('Location: ' . SPENDABEN_ADMIN_URL);
        exit;
    }
    $message = 'Token formulir tidak valid. Muat ulang halaman dan coba kembali.';
    $messageType = 'error';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$needsSetup && isset($_POST['login'])) {
    if (!hash_equals($csrfToken, $submittedCsrfToken)) {
        $message = 'Token formulir tidak valid. Muat ulang halaman dan coba kembali.';
        $messageType = 'error';
    } else {
        $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $statement = $db->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = ? LIMIT 1');
        $statement->execute([$username]);
        $loginUser = $statement->fetch();
        if (!$loginUser || !password_verify($password, $loginUser['password_hash'])) {
            $message = 'Username atau password salah.';
            $messageType = 'error';
        } else {
            session_regenerate_id(true);
            $_SESSION['admin_authenticated'] = true;
            $_SESSION['admin_user_id'] = (int)$loginUser['id'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $needsSetup && isset($_POST['setup'])) {
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirmation = is_string($_POST['password_confirmation'] ?? null) ? $_POST['password_confirmation'] : '';
    if (!hash_equals($csrfToken, $submittedCsrfToken)) {
        $message = 'Token formulir tidak valid. Muat ulang halaman dan coba kembali.';
        $messageType = 'error';
    } elseif (strlen($password) < 8) {
        $message = 'Password minimal 8 karakter.';
        $messageType = 'error';
    } elseif ($password !== $confirmation) {
        $message = 'Konfirmasi password tidak sama.';
        $messageType = 'error';
    } else {
        try {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $statement = $db->prepare('INSERT INTO admin_users (username, password_hash) VALUES (?, ?)');
            $statement->execute(['admin', $passwordHash]);
            session_regenerate_id(true);
            $_SESSION['admin_authenticated'] = true;
            $_SESSION['admin_user_id'] = (int)$db->lastInsertId();
            $message = 'Password admin berhasil dibuat.';
            $messageType = 'success';
        } catch (PDOException $exception) {
            error_log($exception->getMessage());
            $message = 'Akun admin tidak dapat dibuat.';
            $messageType = 'error';
        }
    }
}

$authenticated = !empty($_SESSION['admin_authenticated']);
if ($authenticated && empty($_SESSION['admin_user_id']) && $adminUser) {
    $_SESSION['admin_user_id'] = (int)$adminUser['id'];
}
$currentAdminUser = null;
if ($authenticated) {
    $statement = $db->prepare('SELECT id, username, password_hash FROM admin_users WHERE id = ? LIMIT 1');
    $statement->execute([(int)($_SESSION['admin_user_id'] ?? 0)]);
    $currentAdminUser = $statement->fetch() ?: null;
    if (!$currentAdminUser) {
        unset($_SESSION['admin_authenticated'], $_SESSION['admin_user_id']);
        $authenticated = false;
        $message = 'Akun admin tidak ditemukan. Silakan masuk kembali.';
        $messageType = 'error';
    }
}

if ($authenticated) {
    spendabenEnsureStaffData($db);
}

if ($authenticated && $_SERVER['REQUEST_METHOD'] === 'POST'
    && (isset($_POST['change_password']) || isset($_POST['create_admin']))) {
    if (!hash_equals($csrfToken, $submittedCsrfToken)) {
        $message = 'Token formulir tidak valid. Muat ulang halaman dan coba kembali.';
        $messageType = 'error';
    } elseif (isset($_POST['change_password'])) {
        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';
        $confirmation = is_string($_POST['new_password_confirmation'] ?? null) ? $_POST['new_password_confirmation'] : '';
        if (!password_verify($currentPassword, $currentAdminUser['password_hash'])) {
            $message = 'Password saat ini salah.';
            $messageType = 'error';
        } elseif (strlen($newPassword) < 8) {
            $message = 'Password baru minimal 8 karakter.';
            $messageType = 'error';
        } elseif ($newPassword !== $confirmation) {
            $message = 'Konfirmasi password baru tidak sama.';
            $messageType = 'error';
        } else {
            try {
                $statement = $db->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?');
                $statement->execute([password_hash($newPassword, PASSWORD_DEFAULT), (int)$currentAdminUser['id']]);
                session_regenerate_id(true);
                redirectAfterAdminSave('Password berhasil diperbarui.', 'panel-accounts');
            } catch (PDOException $exception) {
                error_log($exception->getMessage());
                $message = 'Password gagal diperbarui. Coba kembali.';
                $messageType = 'error';
            }
        }
    } else {
        $newUsername = is_string($_POST['new_username'] ?? null) ? trim($_POST['new_username']) : '';
        $newPassword = is_string($_POST['new_admin_password'] ?? null) ? $_POST['new_admin_password'] : '';
        $confirmation = is_string($_POST['new_admin_password_confirmation'] ?? null) ? $_POST['new_admin_password_confirmation'] : '';
        if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/', $newUsername)) {
            $message = 'Username harus 3 sampai 80 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
            $messageType = 'error';
        } elseif (strlen($newPassword) < 8) {
            $message = 'Password admin minimal 8 karakter.';
            $messageType = 'error';
        } elseif ($newPassword !== $confirmation) {
            $message = 'Konfirmasi password admin tidak sama.';
            $messageType = 'error';
        } else {
            try {
                $statement = $db->prepare('INSERT INTO admin_users (username, password_hash) VALUES (?, ?)');
                $statement->execute([$newUsername, password_hash($newPassword, PASSWORD_DEFAULT)]);
                redirectAfterAdminSave('Akun admin berhasil ditambahkan.', 'panel-accounts');
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $message = 'Username tersebut sudah digunakan.';
                } else {
                    error_log($exception->getMessage());
                    $message = 'Akun admin tidak dapat ditambahkan. Coba kembali.';
                }
                $messageType = 'error';
            }
        }
    }
}

$adminUsers = $authenticated
    ? $db->query('SELECT id, username, created_at FROM admin_users ORDER BY id')->fetchAll()
    : [];

$logoConfig = is_readable($logoConfigFile)
    ? json_decode(file_get_contents($logoConfigFile), true)
    : [];
$configuredLogo = is_array($logoConfig) ? ($logoConfig['image'] ?? '') : '';
$currentLogoPath = is_string($configuredLogo)
    && preg_match('~^uploads/logo/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp)$~i', $configuredLogo)
    && is_file(__DIR__ . '/' . $configuredLogo)
    ? $configuredLogo
    : '';

$heroConfig = is_readable($heroConfigFile)
    ? json_decode(file_get_contents($heroConfigFile), true)
    : [];
$legacyImages = is_array($heroConfig['images'] ?? null)
    ? $heroConfig['images']
    : (!empty($heroConfig['image']) ? [$heroConfig['image']] : []);
$activeHeroCount = (int)$db->query('SELECT COUNT(*) FROM hero_banners WHERE is_active = 1')->fetchColumn();
if ($activeHeroCount === 0 && $legacyImages) {
    $insertHero = $db->prepare('INSERT INTO hero_banners (image_path, uploaded_by) VALUES (?, ?)');
    foreach ($legacyImages as $legacyImage) {
        if (is_string($legacyImage)
            && preg_match('~^uploads/hero/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp)$~i', $legacyImage)
            && is_file(__DIR__ . '/' . $legacyImage)) {
            $insertHero->execute([$legacyImage, $adminUser ? (int)$adminUser['id'] : null]);
        }
    }
}

if ($authenticated && $_SERVER['REQUEST_METHOD'] === 'POST'
    && (isset($_POST['save_staff']) || isset($_POST['delete_staff'])
        || isset($_POST['save_program']) || isset($_POST['delete_program'])
        || isset($_POST['save_news']) || isset($_POST['delete_news'])
        || isset($_POST['save_event']) || isset($_POST['delete_event'])
        || isset($_POST['save_statistic']) || isset($_POST['delete_statistic'])
        || isset($_POST['delete_hero']))) {
    if (!hash_equals($csrfToken, $submittedCsrfToken)) {
        $message = 'Token formulir tidak valid. Muat ulang halaman dan coba kembali.';
        $messageType = 'error';
    } else {
        $newStaffPhotoPath = '';
        try {
            if (isset($_POST['save_staff'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                $name = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';
                $position = is_string($_POST['position'] ?? null) ? trim($_POST['position']) : '';
                $detail = is_string($_POST['detail'] ?? null) ? trim($_POST['detail']) : '';
                $category = is_string($_POST['category'] ?? null) ? $_POST['category'] : '';
                $sortOrderInput = is_string($_POST['sort_order'] ?? null) ? $_POST['sort_order'] : '';
                $sortOrder = filter_var($sortOrderInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                if ($name === '' || $position === '' || !in_array($category, ['guru', 'tenaga_kependidikan'], true)) {
                    throw new InvalidArgumentException('Nama, jabatan, dan kategori staf wajib diisi.');
                }
                $textLength = static function ($value) {
                    $length = preg_match_all('/./us', $value);
                    return $length === false ? strlen($value) : $length;
                };
                $nameLength = $textLength($name);
                $positionLength = $textLength($position);
                $detailLength = $textLength($detail);
                if ($nameLength > 180 || $positionLength > 180 || $detailLength > 255) {
                    throw new InvalidArgumentException('Salah satu field melebihi panjang maksimal.');
                }
                if ($sortOrder === false) {
                    throw new InvalidArgumentException('Urutan tampil harus berupa angka nol atau lebih.');
                }

                $existingPhoto = '';
                if ($id > 0) {
                    $statement = $db->prepare('SELECT photo FROM school_staff WHERE id = ?');
                    $statement->execute([$id]);
                    $existingPhoto = $statement->fetchColumn();
                    if ($existingPhoto === false) {
                        throw new InvalidArgumentException('Data guru atau tenaga kependidikan tidak ditemukan.');
                    }
                }

                $photoPath = $existingPhoto;
                $photoFile = $_FILES['photo'] ?? [];
                if (($photoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $newStaffPhotoPath = spendabenUploadStaffPhoto($photoFile);
                    $photoPath = $newStaffPhotoPath;
                } elseif ($id === 0) {
                    throw new InvalidArgumentException('Foto wajib diunggah untuk data staf baru.');
                }

                if ($id > 0) {
                    $statement = $db->prepare(
                        'UPDATE school_staff
                         SET category = ?, name = ?, position = ?, detail = ?, photo = ?, sort_order = ?
                         WHERE id = ?'
                    );
                    $statement->execute([
                        $category,
                        $name,
                        $position,
                        $detail === '' ? null : $detail,
                        $photoPath,
                        $sortOrder,
                        $id
                    ]);
                } else {
                    $statement = $db->prepare(
                        'INSERT INTO school_staff (category, name, position, detail, photo, sort_order)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $statement->execute([
                        $category,
                        $name,
                        $position,
                        $detail === '' ? null : $detail,
                        $photoPath,
                        $sortOrder
                    ]);
                }
                if ($newStaffPhotoPath !== '' && $existingPhoto !== '') {
                    spendabenDeleteUnusedStaffPhoto($db, $existingPhoto);
                }
                redirectAfterAdminSave('Data guru dan tenaga kependidikan berhasil disimpan.', 'panel-staff');
            } elseif (isset($_POST['delete_staff'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new InvalidArgumentException('Data staf tidak valid.');
                }
                $statement = $db->prepare('SELECT photo FROM school_staff WHERE id = ?');
                $statement->execute([$id]);
                $photoPath = $statement->fetchColumn();
                if ($photoPath === false) {
                    throw new InvalidArgumentException('Data staf tidak ditemukan.');
                }
                $statement = $db->prepare('DELETE FROM school_staff WHERE id = ?');
                $statement->execute([$id]);
                spendabenDeleteUnusedStaffPhoto($db, $photoPath);
                redirectAfterAdminSave('Data staf berhasil dihapus.', 'panel-staff');
            } elseif (isset($_POST['delete_hero'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new InvalidArgumentException('Gambar hero tidak valid.');
                }
                $statement = $db->prepare('SELECT image_path FROM hero_banners WHERE id = ? AND is_active = 1');
                $statement->execute([$id]);
                $imagePath = $statement->fetchColumn();
                if (!$imagePath) {
                    throw new InvalidArgumentException('Gambar hero tidak ditemukan.');
                }
                $statement = $db->prepare('UPDATE hero_banners SET is_active = 0 WHERE id = ?');
                $statement->execute([$id]);
                $statement = $db->prepare('SELECT COUNT(*) FROM hero_banners WHERE image_path = ? AND is_active = 1');
                $statement->execute([$imagePath]);
                if ((int)$statement->fetchColumn() === 0
                    && preg_match('~^uploads/hero/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp)$~i', $imagePath)
                    && is_file(__DIR__ . '/' . $imagePath)) {
                    @unlink(__DIR__ . '/' . $imagePath);
                }
                redirectAfterAdminSave('Foto slideshow berhasil dihapus.');
            } elseif (isset($_POST['save_program'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                $title = trim($_POST['title'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $icon = trim($_POST['icon'] ?? '');
                $sortOrder = max(0, (int)($_POST['sort_order'] ?? 0));
                $isPublished = isset($_POST['is_published']) ? 1 : 0;
                if ($title === '' || $description === '') {
                    throw new InvalidArgumentException('Judul dan deskripsi program wajib diisi.');
                }
                $slug = createContentSlug($title);
                if ($id > 0) {
                    $statement = $db->prepare('UPDATE school_programs SET title = ?, slug = ?, description = ?, icon = ?, sort_order = ?, is_published = ? WHERE id = ?');
                    $statement->execute([$title, $slug, $description, $icon, $sortOrder, $isPublished, $id]);
                } else {
                    $statement = $db->prepare('INSERT INTO school_programs (title, slug, description, icon, sort_order, is_published) VALUES (?, ?, ?, ?, ?, ?)');
                    $statement->execute([$title, $slug, $description, $icon, $sortOrder, $isPublished]);
                }
                redirectAfterAdminSave('Program berhasil disimpan.');
            } elseif (isset($_POST['delete_program'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new InvalidArgumentException('Program tidak valid.');
                }
                $statement = $db->prepare('DELETE FROM school_programs WHERE id = ?');
                $statement->execute([$id]);
                redirectAfterAdminSave('Program berhasil dihapus.');
            } elseif (isset($_POST['save_news'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                $title = trim($_POST['title'] ?? '');
                $category = trim($_POST['category'] ?? '');
                $excerpt = trim($_POST['excerpt'] ?? '');
                $content = trim($_POST['content'] ?? '');
                $status = $_POST['status'] ?? 'draft';
                if ($title === '' || $category === '' || $content === '') {
                    throw new InvalidArgumentException('Judul, kategori, dan isi berita wajib diisi.');
                }
                if (!in_array($status, ['draft', 'published', 'archived'], true)) {
                    throw new InvalidArgumentException('Status berita tidak valid.');
                }
                $slug = createContentSlug($title);
                $publishedAt = $status === 'published' ? date('Y-m-d H:i:s') : null;
                if ($id > 0) {
                    $statement = $db->prepare('UPDATE school_news SET title = ?, slug = ?, category = ?, excerpt = ?, content = ?, status = ?, published_at = ? WHERE id = ?');
                    $statement->execute([$title, $slug, $category, $excerpt, $content, $status, $publishedAt, $id]);
                } else {
                    $statement = $db->prepare('INSERT INTO school_news (title, slug, category, excerpt, content, status, published_at) VALUES (?, ?, ?, ?, ?, ?, ?)');
                    $statement->execute([$title, $slug, $category, $excerpt, $content, $status, $publishedAt]);
                }
                redirectAfterAdminSave('Berita berhasil disimpan.');
            } elseif (isset($_POST['delete_news'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new InvalidArgumentException('Berita tidak valid.');
                }
                $statement = $db->prepare('DELETE FROM school_news WHERE id = ?');
                $statement->execute([$id]);
                redirectAfterAdminSave('Berita berhasil dihapus.');
            } elseif (isset($_POST['save_event'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                $title = trim($_POST['title'] ?? '');
                $description = trim($_POST['description'] ?? '');
                $location = trim($_POST['location'] ?? '');
                $startInput = trim($_POST['starts_at'] ?? '');
                $endInput = trim($_POST['ends_at'] ?? '');
                $status = $_POST['status'] ?? 'scheduled';
                $startTimestamp = strtotime($startInput);
                $endTimestamp = $endInput === '' ? null : strtotime($endInput);
                if ($title === '' || $startTimestamp === false) {
                    throw new InvalidArgumentException('Judul dan waktu mulai agenda wajib diisi.');
                }
                if ($endInput !== '' && $endTimestamp === false) {
                    throw new InvalidArgumentException('Waktu selesai agenda tidak valid.');
                }
                if (!in_array($status, ['scheduled', 'completed', 'cancelled'], true)) {
                    throw new InvalidArgumentException('Status agenda tidak valid.');
                }
                $startsAt = date('Y-m-d H:i:s', $startTimestamp);
                $endsAt = $endTimestamp === null ? null : date('Y-m-d H:i:s', $endTimestamp);
                if ($id > 0) {
                    $statement = $db->prepare('UPDATE school_events SET title = ?, description = ?, location = ?, starts_at = ?, ends_at = ?, status = ? WHERE id = ?');
                    $statement->execute([$title, $description, $location, $startsAt, $endsAt, $status, $id]);
                } else {
                    $statement = $db->prepare('INSERT INTO school_events (title, description, location, starts_at, ends_at, status) VALUES (?, ?, ?, ?, ?, ?)');
                    $statement->execute([$title, $description, $location, $startsAt, $endsAt, $status]);
                }
                redirectAfterAdminSave('Agenda berhasil disimpan.');
            } elseif (isset($_POST['delete_event'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new InvalidArgumentException('Agenda tidak valid.');
                }
                $statement = $db->prepare('DELETE FROM school_events WHERE id = ?');
                $statement->execute([$id]);
                redirectAfterAdminSave('Agenda berhasil dihapus.');
            } elseif (isset($_POST['save_statistic'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT) ?: 0;
                $label = trim($_POST['label'] ?? '');
                $amountInput = trim($_POST['amount'] ?? '');
                $unit = trim($_POST['unit'] ?? '');
                $sortOrder = max(0, (int)($_POST['sort_order'] ?? 0));
                $isPublished = isset($_POST['is_published']) ? 1 : 0;
                if ($label === '') {
                    throw new InvalidArgumentException('Nama statistik wajib diisi.');
                }
                $amount = null;
                if ($amountInput !== '') {
                    $amount = filter_var($amountInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
                    if ($amount === false) {
                        throw new InvalidArgumentException('Jumlah harus berupa angka bulat nol atau lebih.');
                    }
                }
                if ($id > 0) {
                    $statement = $db->prepare('UPDATE school_statistics SET label = ?, amount = ?, unit = ?, sort_order = ?, is_published = ? WHERE id = ?');
                    $statement->execute([$label, $amount, $unit === '' ? null : $unit, $sortOrder, $isPublished, $id]);
                } else {
                    $statement = $db->prepare('INSERT INTO school_statistics (label, amount, unit, sort_order, is_published) VALUES (?, ?, ?, ?, ?)');
                    $statement->execute([$label, $amount, $unit === '' ? null : $unit, $sortOrder, $isPublished]);
                }
                redirectAfterAdminSave('Statistik sekolah berhasil disimpan.', 'panel-statistics');
            } elseif (isset($_POST['delete_statistic'])) {
                $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
                if (!$id) {
                    throw new InvalidArgumentException('Statistik tidak valid.');
                }
                $statement = $db->prepare('DELETE FROM school_statistics WHERE id = ?');
                $statement->execute([$id]);
                redirectAfterAdminSave('Statistik sekolah berhasil dihapus.', 'panel-statistics');
            }
        } catch (InvalidArgumentException $exception) {
            if ($newStaffPhotoPath !== '') {
                spendabenRemoveStaffPhotoFile($newStaffPhotoPath);
            }
            $message = $exception->getMessage();
            $messageType = 'error';
        } catch (PDOException $exception) {
            if ($newStaffPhotoPath !== '') {
                spendabenRemoveStaffPhotoFile($newStaffPhotoPath);
            }
            error_log($exception->getMessage());
            $message = isset($_POST['save_staff']) || isset($_POST['delete_staff'])
                ? 'Data guru atau tenaga kependidikan tidak dapat disimpan.'
                : 'Perubahan tidak dapat disimpan. Periksa apakah judul atau slug sudah dipakai.';
            $messageType = 'error';
        } catch (RuntimeException $exception) {
            if ($newStaffPhotoPath !== '') {
                spendabenRemoveStaffPhotoFile($newStaffPhotoPath);
            }
            $message = $exception->getMessage();
            $messageType = 'error';
        }
    }
}

if ($authenticated && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_logo'])) {
    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        $message = 'Token formulir tidak valid. Muat ulang halaman dan coba kembali.';
        $messageType = 'error';
    } else {
        $file = $_FILES['logo_image'] ?? [];
        $uploadError = $file['error'] ?? UPLOAD_ERR_NO_FILE;
        if ($uploadError === UPLOAD_ERR_INI_SIZE || $uploadError === UPLOAD_ERR_FORM_SIZE) {
            $message = 'Ukuran logo maksimal 5 MB.';
            $messageType = 'error';
        } elseif ($uploadError !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
            $message = 'Pilih file logo yang valid untuk diunggah.';
            $messageType = 'error';
        } elseif (($file['size'] ?? 0) > 5 * 1024 * 1024) {
            $message = 'Ukuran logo maksimal 5 MB.';
            $messageType = 'error';
        } else {
            $allowedTypes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];
            $temporaryPath = $file['tmp_name'];
            $mimeType = (new finfo(FILEINFO_MIME_TYPE))->file($temporaryPath);
            $imageSize = @getimagesize($temporaryPath);
            if (!isset($allowedTypes[$mimeType]) || $imageSize === false) {
                $message = 'File logo harus berupa gambar JPG, PNG, atau WebP.';
                $messageType = 'error';
            } else {
                $uploadDirectory = __DIR__ . '/uploads/logo';
                if (!is_dir($uploadDirectory) && !@mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
                    $message = 'Folder upload logo tidak dapat dibuat.';
                    $messageType = 'error';
                } else {
                    $filename = 'logo-' . bin2hex(random_bytes(8)) . '.' . $allowedTypes[$mimeType];
                    $relativePath = 'uploads/logo/' . $filename;
                    if (!move_uploaded_file($temporaryPath, $uploadDirectory . '/' . $filename)) {
                        $message = 'Logo gagal dipindahkan ke folder upload.';
                        $messageType = 'error';
                    } else {
                        $configJson = json_encode(['image' => $relativePath], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                        $temporaryConfigFile = $configJson === false ? false : @tempnam(__DIR__, '.logo-config-');
                        if ($temporaryConfigFile === false) {
                            @unlink(__DIR__ . '/' . $relativePath);
                            $message = 'File konfigurasi logo tidak dapat dibuat.';
                            $messageType = 'error';
                        } else {
                            $writtenBytes = @file_put_contents($temporaryConfigFile, $configJson, LOCK_EX);
                            if ($writtenBytes !== strlen($configJson) || !@rename($temporaryConfigFile, $logoConfigFile)) {
                                @unlink($temporaryConfigFile);
                                @unlink(__DIR__ . '/' . $relativePath);
                                $message = 'Konfigurasi logo gagal disimpan.';
                                $messageType = 'error';
                            } else {
                                $previousLogoPath = $currentLogoPath;
                                $currentLogoPath = $relativePath;
                                if ($previousLogoPath !== ''
                                    && $previousLogoPath !== $currentLogoPath
                                    && preg_match('~^uploads/logo/[A-Za-z0-9._-]+\.(?:jpg|jpeg|png|webp)$~i', $previousLogoPath)
                                    && is_file(__DIR__ . '/' . $previousLogoPath)) {
                                    @unlink(__DIR__ . '/' . $previousLogoPath);
                                }
                                $message = 'Logo sekolah berhasil diperbarui.';
                                $messageType = 'success';
                            }
                        }
                    }
                }
            }
        }
    }
}

if ($authenticated && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload'])
    && !hash_equals($csrfToken, $submittedCsrfToken)) {
    $message = 'Token formulir tidak valid. Muat ulang halaman dan coba kembali.';
    $messageType = 'error';
}

if ($authenticated && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload'])
    && hash_equals($csrfToken, $submittedCsrfToken)) {
    $files = $_FILES['hero_images'] ?? null;
    $validatedFiles = [];
    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (!$files || !is_array($files['name']) || count($files['name']) === 0) {
        $message = 'Pilih dan crop setidaknya satu gambar.';
        $messageType = 'error';
    } else {
        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
        foreach ($files['name'] as $index => $originalName) {
            if (($files['error'][$index] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || !is_uploaded_file($files['tmp_name'][$index] ?? '')) {
                $message = 'Salah satu gambar gagal diunggah.';
                $messageType = 'error';
                break;
            }

            $temporaryPath = $files['tmp_name'][$index];
            $mimeType = $fileInfo->file($temporaryPath);
            $imageSize = @getimagesize($temporaryPath);
            if (!isset($allowedTypes[$mimeType]) || $imageSize === false) {
                $message = 'Semua file harus berupa gambar JPG, PNG, atau WebP.';
                $messageType = 'error';
                break;
            }
            if ($files['size'][$index] > 5 * 1024 * 1024) {
                $message = 'Ukuran setiap gambar maksimal 5 MB.';
                $messageType = 'error';
                break;
            }

            $validatedFiles[] = [
                'temporary_path' => $temporaryPath,
                'extension' => $allowedTypes[$mimeType]
            ];
        }

        if ($message === '' && count($validatedFiles) > 0) {
            $uploadDirectory = __DIR__ . '/uploads/hero';
            if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true)) {
                $message = 'Folder upload tidak dapat dibuat.';
                $messageType = 'error';
            } else {
                $storedImages = [];
                foreach ($validatedFiles as $validatedFile) {
                    $filename = 'hero-' . bin2hex(random_bytes(8)) . '.' . $validatedFile['extension'];
                    $destination = $uploadDirectory . '/' . $filename;
                    if (!move_uploaded_file($validatedFile['temporary_path'], $destination)) {
                        foreach ($storedImages as $storedImage) {
                            @unlink(__DIR__ . '/' . $storedImage);
                        }
                        $storedImages = [];
                        $message = 'Gambar gagal dipindahkan ke folder upload.';
                        $messageType = 'error';
                        break;
                    }
                    $storedImages[] = 'uploads/hero/' . $filename;
                }

                if ($message === '' && count($storedImages) === count($validatedFiles)) {
                    try {
                        $db->beginTransaction();
                        $statement = $db->prepare('INSERT INTO hero_banners (image_path, uploaded_by) VALUES (?, ?)');
                        foreach ($storedImages as $storedImage) {
                            $statement->execute([$storedImage, $_SESSION['admin_user_id'] ?? null]);
                        }
                        $db->commit();
                        $message = count($storedImages) . ' gambar berhasil ditambahkan ke slideshow hero.';
                        $messageType = 'success';
                    } catch (PDOException $exception) {
                        if ($db->inTransaction()) {
                            $db->rollBack();
                        }
                        error_log($exception->getMessage());
                        foreach ($storedImages as $storedImage) {
                            @unlink(__DIR__ . '/' . $storedImage);
                        }
                        $message = 'Slideshow database tidak dapat diperbarui.';
                        $messageType = 'error';
                    }
                }
            }
        } elseif ($message === '') {
            $message = 'Pilih dan crop setidaknya satu gambar.';
            $messageType = 'error';
        }
    }
}

$heroRows = $db->query('SELECT id, image_path FROM hero_banners WHERE is_active = 1 ORDER BY id')->fetchAll();
$currentImages = array_column($heroRows, 'image_path');
$currentHero = !empty($currentImages[0]) ? $currentImages[0] : '';
$escape = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$programRows = $db->query('SELECT id, title, description, icon, sort_order, is_published FROM school_programs ORDER BY sort_order, id')->fetchAll();
$newsRows = $db->query('SELECT id, title, category, excerpt, content, status FROM school_news ORDER BY created_at DESC, id DESC LIMIT 50')->fetchAll();
$eventRows = $db->query('SELECT id, title, description, location, starts_at, ends_at, status FROM school_events ORDER BY starts_at DESC, id DESC LIMIT 50')->fetchAll();
$statisticRows = $db->query('SELECT id, label, amount, unit, sort_order, is_published FROM school_statistics ORDER BY sort_order, id')->fetchAll();
$staffRows = $authenticated
    ? $db->query(
        "SELECT id, category, name, position, detail, photo, sort_order
         FROM school_staff
         ORDER BY FIELD(category, 'guru', 'tenaga_kependidikan'), sort_order, id"
    )->fetchAll()
    : [];
$dashboardCounts = $db->query(
    "SELECT
        (SELECT COUNT(*) FROM hero_banners WHERE is_active = 1) AS heroes,
        (SELECT COUNT(*) FROM school_programs) AS programs,
        (SELECT COUNT(*) FROM school_news WHERE status = 'published') AS news,
        (SELECT COUNT(*) FROM school_events WHERE status = 'scheduled') AS events"
)->fetch();

$programToEdit = ['id' => 0, 'title' => '', 'description' => '', 'icon' => '', 'sort_order' => 0, 'is_published' => 1];
$editProgramId = filter_input(INPUT_GET, 'edit_program', FILTER_VALIDATE_INT);
if ($editProgramId) {
    $statement = $db->prepare('SELECT id, title, description, icon, sort_order, is_published FROM school_programs WHERE id = ?');
    $statement->execute([$editProgramId]);
    $programToEdit = $statement->fetch() ?: $programToEdit;
}

$newsToEdit = ['id' => 0, 'title' => '', 'category' => 'INFORMASI', 'excerpt' => '', 'content' => '', 'status' => 'draft'];
$editNewsId = filter_input(INPUT_GET, 'edit_news', FILTER_VALIDATE_INT);
if ($editNewsId) {
    $statement = $db->prepare('SELECT id, title, category, excerpt, content, status FROM school_news WHERE id = ?');
    $statement->execute([$editNewsId]);
    $newsToEdit = $statement->fetch() ?: $newsToEdit;
}

$eventToEdit = ['id' => 0, 'title' => '', 'description' => '', 'location' => '', 'starts_at' => '', 'ends_at' => '', 'status' => 'scheduled'];
$editEventId = filter_input(INPUT_GET, 'edit_event', FILTER_VALIDATE_INT);
if ($editEventId) {
    $statement = $db->prepare('SELECT id, title, description, location, starts_at, ends_at, status FROM school_events WHERE id = ?');
    $statement->execute([$editEventId]);
    $eventToEdit = $statement->fetch() ?: $eventToEdit;
}

$statisticToEdit = ['id' => 0, 'label' => '', 'amount' => null, 'unit' => '', 'sort_order' => 0, 'is_published' => 1];
$editStatisticId = filter_input(INPUT_GET, 'edit_statistic', FILTER_VALIDATE_INT);
if ($editStatisticId) {
    $statement = $db->prepare('SELECT id, label, amount, unit, sort_order, is_published FROM school_statistics WHERE id = ?');
    $statement->execute([$editStatisticId]);
    $statisticToEdit = $statement->fetch() ?: $statisticToEdit;
}

$staffToEdit = [
    'id' => 0,
    'category' => 'guru',
    'name' => '',
    'position' => '',
    'detail' => '',
    'photo' => '',
    'sort_order' => 0
];
foreach ($staffRows as $staffRow) {
    if ($staffRow['category'] === 'guru') {
        $staffToEdit['sort_order'] = max($staffToEdit['sort_order'], (int)$staffRow['sort_order'] + 1);
    }
}
$editStaffId = filter_input(INPUT_GET, 'edit_staff', FILTER_VALIDATE_INT);
if ($editStaffId) {
    $statement = $db->prepare(
        'SELECT id, category, name, position, detail, photo, sort_order FROM school_staff WHERE id = ?'
    );
    $statement->execute([$editStaffId]);
    $staffToEdit = $statement->fetch() ?: $staffToEdit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Panel Admin | Spendaben</title>
<script>if(localStorage.getItem("spendaben-theme")==="dark")document.documentElement.dataset.theme="dark";</script>
<style>
:root{--navy:#102b50;--blue:#1d5b91;--ink:#18304b;--muted:#63758a}
*{box-sizing:border-box}body{margin:0;min-height:100vh;font-family:Inter,ui-sans-serif,system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink);background:linear-gradient(135deg,#dceaf3,#eef5fa)}
[hidden]{display:none!important}
.shell{width:min(980px,calc(100% - 32px));margin:auto;padding:42px 0}.topbar{display:flex;align-items:center;justify-content:space-between;margin-bottom:22px}.brand{display:flex;align-items:center;gap:12px;font-weight:800;color:#153655}.brand span{width:46px;height:46px;border:1px solid #fff;border-radius:15px;background:rgba(255,255,255,.58);backdrop-filter:blur(16px);display:grid;place-items:center;color:#1d5b91}.topbar a,.topbar button{border:1px solid #c9dbe7;border-radius:12px;background:rgba(255,255,255,.72);backdrop-filter:blur(14px);color:#235679;padding:10px 14px;text-decoration:none;font-size:13px;font-weight:700;cursor:pointer}
.panel{display:grid;grid-template-columns:1fr 1.25fr;gap:18px}.card{border:1px solid rgba(255,255,255,.9);border-radius:24px;background:rgba(255,255,255,.68);box-shadow:0 18px 50px rgba(27,72,105,.12);backdrop-filter:blur(18px);padding:26px}.card h1,.card h2{margin:0 0 8px;color:#153655}.card p{margin:0 0 20px;color:var(--muted);font-size:13px;line-height:1.7}.preview{min-height:330px;border-radius:18px;border:1px solid #fff;background:#cadde9 center/cover no-repeat}.preview-empty{min-height:330px;border-radius:18px;border:1px dashed #9bb7c8;display:grid;place-items:center;text-align:center;padding:30px;color:#607b8e}.message{margin-bottom:16px;padding:12px 14px;border-radius:12px;font-size:13px;border:1px solid}.message.success{background:#edf8f1;color:#27704a;border-color:#b9dec8}.message.error{background:#fff1f1;color:#9b3e3e;border-color:#ecc6c6}.message.info{background:#edf5fb;color:#39698a;border-color:#bdd5e5}
.admin-nav{display:flex;gap:10px;flex-wrap:wrap;margin:20px 0}.admin-nav a{padding:10px 14px;border:1px solid #fff;border-radius:12px;background:rgba(255,255,255,.65);backdrop-filter:blur(12px);color:#235679;font-size:13px;font-weight:800;text-decoration:none}.cms-section{scroll-margin-top:20px;margin-top:22px;padding:24px;border:1px solid #fff;border-radius:24px;background:rgba(255,255,255,.58);box-shadow:0 16px 40px rgba(27,72,105,.08);backdrop-filter:blur(16px)}.cms-section h2{margin:0 0 8px;color:#153655}.cms-grid{display:grid;grid-template-columns:1fr 1fr;gap:20px}.cms-form{padding:18px;border:1px solid #dfeaf1;border-radius:16px;background:rgba(255,255,255,.72)}.cms-form input[type=text],.cms-form input[type=password],.cms-form input[type=number],.cms-form input[type=datetime-local],.cms-form select,.cms-form textarea{width:100%;border:1px solid #cad9e4;border-radius:10px;background:#fff;padding:11px;font:inherit}.cms-form textarea{min-height:110px;resize:vertical}.cms-form .check{display:flex;align-items:center;gap:8px}.cms-list{display:grid;gap:10px}.cms-row{padding:14px;border:1px solid #dfeaf1;border-radius:14px;background:rgba(255,255,255,.72)}.cms-row strong{display:block;color:#1b496a}.cms-row p{margin:6px 0;color:var(--muted);font-size:12px;line-height:1.5}.logo-preview,.logo-placeholder{display:grid;width:132px;height:132px;place-items:center;object-fit:contain;padding:12px;border:1px solid #efedf3;border-radius:12px;background:#fff;color:#8c57ef;font-size:48px}.cms-actions{display:flex;gap:8px;align-items:center}.cms-actions a,.cms-actions button{border:1px solid #c9dbe7;border-radius:9px;background:#fff;color:#235679;padding:8px 11px;font-size:12px;font-weight:800;text-decoration:none;cursor:pointer}.cms-actions button{color:#9b3e3e}.cms-actions form{margin:0}.cms-table-wrap{width:100%;min-width:0;max-width:100%;overflow-x:auto;border:1px solid #efedf3;border-radius:11px;background:#fff}.cms-table{width:100%;min-width:540px;border-collapse:collapse;text-align:left;font-size:12px}.cms-table th,.cms-table td{padding:12px 14px;border-bottom:1px solid #efedf3;vertical-align:middle}.cms-table th{background:#f8f7fb;color:#8a8498;font-size:10px;letter-spacing:.6px;text-transform:uppercase;white-space:nowrap}.cms-table tbody tr:last-child td{border-bottom:0}.cms-table tbody tr:hover{background:#faf9fd}.cms-table td:first-child{color:#514b64;font-weight:700}.cms-table .table-description{min-width:190px;max-width:320px;white-space:normal;color:#8a8498;font-weight:400}.cms-table .cms-actions{flex-wrap:nowrap}.table-status{display:inline-block;padding:5px 8px;border-radius:999px;background:#f0edf5;color:#716b7e;font-size:10px;font-weight:800;white-space:nowrap}.table-status.active{background:#e8f8e9;color:#438d3c}.table-status.draft{background:#fff3dc;color:#a67817}.hero-table-image{display:block;width:126px;aspect-ratio:16/9;object-fit:cover;border-radius:7px}.hero-image-list{margin-top:14px}
.staff-table-image{width:46px;height:58px;object-fit:cover;border-radius:7px}
label{display:block;margin:14px 0 7px;font-size:12px;font-weight:800;color:#315570}.password-input,input[type=file]{width:100%;border:1px solid #cad9e4;border-radius:12px;background:rgba(255,255,255,.86);padding:12px 13px;font:inherit}input[type=file]{padding:9px}.password-field{position:relative}.password-field .password-input{padding-right:100px}.password-toggle{position:absolute;top:50%;right:9px;transform:translateY(-50%);border:0;border-radius:7px;background:transparent;color:#1d5b91;padding:6px 8px;font:inherit;font-size:12px;font-weight:800;cursor:pointer}.password-toggle:hover{background:#e8f2f8}.submit{width:100%;border:0;border-radius:12px;background:linear-gradient(135deg,#1d5b91,#2d819e);color:white;padding:13px;font-weight:800;cursor:pointer;margin-top:14px}.submit:disabled{opacity:.5;cursor:not-allowed}.login{max-width:420px;margin:10vh auto}.login .card{padding:32px}.login-actions{display:flex;gap:8px}.crop-editor{margin-top:16px}.crop-stage{position:relative;width:100%;aspect-ratio:16/9;overflow:hidden;border:1px solid #c5d8e5;border-radius:16px;background:#102b50;touch-action:none;cursor:grab}.crop-stage.dragging{cursor:grabbing}.crop-stage img{position:absolute;max-width:none;user-select:none;-webkit-user-drag:none;pointer-events:none}.crop-controls{display:flex;align-items:center;gap:12px;margin-top:12px}.crop-controls label{margin:0;white-space:nowrap}.crop-controls input{width:100%;accent-color:#1d5b91}.crop-actions{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:12px}.crop-actions .submit{width:auto;margin:0;padding:11px 16px}.crop-help,.crop-status{font-size:12px;color:var(--muted);line-height:1.55}.crop-status{margin:8px 0 0}.crop-status.error{color:#9b3e3e}.crop-nav{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:10px}.crop-nav button{border:1px solid #c9dbe7;border-radius:10px;background:rgba(255,255,255,.8);color:#235679;padding:9px 13px;font-weight:700;cursor:pointer}.crop-nav button:disabled{opacity:.45;cursor:not-allowed}.crop-count{font-size:12px;color:#315570;font-weight:800}
@media(max-width:760px){.panel,.cms-grid{grid-template-columns:1fr}.preview,.preview-empty{min-height:220px}.shell{padding:24px 0}}
:root{--purple:#8c57ef;--purple-dark:#7040d5;--surface:#fff;--page:#f4f5fa;--text:#514b64;--soft-text:#8a8498}
body{min-height:100vh;background:var(--page);color:var(--text)}
.admin-layout{display:flex;min-height:100vh}
.sidebar{position:sticky;top:0;display:flex;flex:0 0 250px;flex-direction:column;height:100vh;padding:18px 14px;background:#fff;border-right:1px solid #e8e7ef;z-index:30;transition:transform .25s ease}
.sidebar-brand{display:flex;align-items:center;gap:12px;padding:4px 8px 26px;color:#514b64;text-decoration:none;font-size:20px;letter-spacing:.5px}
.sidebar-brand span{display:grid;place-items:center;width:34px;height:34px;border-radius:10px;background:linear-gradient(135deg,#b889ff,#8552e8);color:#fff;font-size:19px;font-weight:900}
.sidebar-section{margin:18px 10px 8px;color:#aaa5b5;font-size:10px;font-weight:800;letter-spacing:1px;text-transform:uppercase}
.sidebar-nav{display:grid;gap:5px}
.sidebar-nav a,.sidebar-bottom a,.sidebar-bottom button{display:flex;align-items:center;gap:12px;min-height:42px;padding:10px 12px;border:0;border-radius:0 22px 22px 0;background:transparent;color:#655f72;font-size:14px;text-decoration:none;text-align:left;cursor:pointer}
.sidebar-nav a span{width:20px;text-align:center;font-size:16px}
.sidebar-nav a:hover,.sidebar-bottom a:hover,.sidebar-bottom button:hover{background:#f3eefc;color:var(--purple-dark)}
.sidebar-nav a.active{background:linear-gradient(100deg,#a878fb,#8a54ef);color:#fff;box-shadow:0 5px 12px #9a6be63c}
.sidebar-bottom{margin-top:auto;border-top:1px solid #eeeef3;padding-top:12px}
.sidebar-bottom form{margin:0}
.sidebar-bottom button{width:100%;font-family:inherit}
.sidebar-overlay{display:none}
.dashboard-main{flex:1;min-width:0}
.dashboard-topbar{position:sticky;top:0;z-index:20;display:flex;align-items:center;justify-content:space-between;height:68px;padding:0 28px;background:rgba(255,255,255,.92);border-bottom:1px solid #ebeaf0;backdrop-filter:blur(16px)}
.topbar-left,.topbar-right{display:flex;align-items:center;gap:16px}
.topbar-actions{display:flex;align-items:center;gap:10px}
.theme-toggle{display:inline-flex;align-items:center;justify-content:center;gap:7px;min-height:38px;padding:8px 12px;border:1px solid #e4e1eb;border-radius:10px;background:#fff;color:#655f72;font:inherit;font-size:12px;font-weight:800;cursor:pointer;white-space:nowrap}
.theme-toggle:hover{border-color:#b99af4;color:var(--purple-dark);background:#faf8ff}
.theme-icon{font-size:16px;line-height:1}
.sidebar-toggle{display:none;width:38px;height:38px;border:0;border-radius:10px;background:#f2effa;color:#7251a7;font-size:18px;cursor:pointer}
.admin-search{display:flex;align-items:center;gap:9px;width:min(330px,40vw);padding:9px 13px;border:1px solid #e1dfe8;border-radius:24px;background:#fafafd;color:#9a95a4}
.admin-search input{width:100%;border:0;outline:0;background:transparent;color:#514b64;font:inherit;font-size:13px}
.db-status{display:flex;align-items:center;gap:7px;color:#706b7a;font-size:12px}
.db-status:before{content:"";width:8px;height:8px;border-radius:50%;background:#56ca82;box-shadow:0 0 0 3px #e6f8ed}
.topbar-website{padding:9px 13px;border:1px solid #e4e1eb;border-radius:10px;color:#655f72;text-decoration:none;font-size:12px;font-weight:700}
.topbar-website:hover{border-color:#b99af4;color:var(--purple-dark)}
.admin-avatar{display:grid;place-items:center;width:36px;height:36px;border-radius:50%;background:linear-gradient(135deg,#a778f4,#7150c8);color:#fff;font-size:12px;font-weight:900}
.main-content{padding:26px 28px 48px}
.shell{width:min(1380px,100%);margin:0 auto;padding:0}
.topbar{display:none}
.dashboard-welcome{display:flex;align-items:center;justify-content:space-between;gap:18px;margin:0 0 20px;padding:22px 25px;border:1px solid #fff;border-radius:14px;background:linear-gradient(110deg,#fff 0%,#fff 72%,#f3edff 72%,#fbf9ff 100%);box-shadow:0 3px 14px #3125530c;scroll-margin-top:86px}
.dashboard-welcome h1{margin:0 0 5px;color:#514b64;font-size:22px}.dashboard-welcome p{margin:0;color:var(--soft-text);font-size:13px}
.welcome-link{padding:10px 14px;border-radius:8px;background:var(--purple);color:#fff;text-decoration:none;font-size:12px;font-weight:800;white-space:nowrap;box-shadow:0 4px 10px #8c57ef36}
.overview-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:16px;margin-bottom:20px}
.overview-card{display:flex;align-items:center;gap:13px;min-height:96px;padding:17px;border:1px solid #fff;border-radius:13px;background:#fff;box-shadow:0 3px 14px #3125530c;text-decoration:none;color:inherit;transition:transform .2s,box-shadow .2s}
.overview-card:hover{transform:translateY(-3px);box-shadow:0 8px 20px #31255316}
.overview-icon{display:grid;place-items:center;flex:0 0 44px;height:44px;border-radius:11px;background:#f1eaff;color:#8c57ef;font-size:19px}
.overview-card:nth-child(2) .overview-icon{background:#e8f8e9;color:#55ba4b}.overview-card:nth-child(3) .overview-icon{background:#fff3dc;color:#e6a51a}.overview-card:nth-child(4) .overview-icon{background:#e6f6ff;color:#22a6d6}
.overview-card small{display:block;color:#9a95a4;font-size:11px}.overview-card strong{display:block;margin-top:3px;color:#514b64;font-size:22px}
.admin-nav{margin:0 0 18px}.admin-nav a{border:1px solid #e7e4ed;border-radius:9px;background:#fff;backdrop-filter:none;color:#655f72;font-size:12px}.admin-nav a:hover{border-color:#b99af4;color:var(--purple-dark)}
.panel{grid-template-columns:1fr 1.15fr;gap:16px;scroll-margin-top:86px}.panel>*,.cms-grid>*{min-width:0}.card,.cms-section{border:1px solid #fff;border-radius:14px;background:#fff;backdrop-filter:none;box-shadow:0 3px 14px #3125530c}.card{padding:22px}.card h1,.card h2,.cms-section h2{color:#514b64}.card p,.cms-section>p{color:#8a8498}.cms-section{margin-top:18px;padding:22px;scroll-margin-top:86px}.cms-form,.cms-row{border-color:#efedf3;border-radius:11px;background:#fff}.cms-form input[type=text],.cms-form input[type=number],.cms-form input[type=datetime-local],.cms-form select,.cms-form textarea{border-color:#dedbe6;border-radius:8px}.cms-row strong{color:#514b64}.cms-actions a,.cms-actions button{border-color:#e4e1eb;border-radius:7px}.submit{border-radius:8px;background:var(--purple);box-shadow:0 3px 8px #8c57ef2e}.submit:hover{background:var(--purple-dark)}
.message{border-radius:9px}.login{margin:5vh auto}.login-shell .topbar{display:flex}.login .card{border-radius:14px;background:#fff;backdrop-filter:none}
@media(max-width:1100px){.overview-grid{grid-template-columns:repeat(2,1fr)}}
@media(max-width:850px){.sidebar{position:fixed;left:0;transform:translateX(-100%);box-shadow:12px 0 28px #1711261c}.admin-layout.sidebar-open .sidebar{transform:translateX(0)}.admin-layout.sidebar-open .sidebar-overlay{position:fixed;inset:0;z-index:25;display:block;border:0;background:#17112666}.sidebar-toggle{display:block}.main-content{padding:20px 16px 36px}.dashboard-topbar{padding:0 16px}.db-status{display:none}}
@media(max-width:560px){.admin-search{width:min(200px,42vw)}.topbar-website{display:none}.overview-grid{grid-template-columns:1fr 1fr;gap:10px}.overview-card{min-height:82px;padding:12px}.overview-icon{flex-basis:38px;height:38px}.overview-card strong{font-size:19px}.dashboard-welcome{align-items:flex-start;flex-direction:column;padding:18px}.main-content{padding:16px 12px 30px}.panel{grid-template-columns:1fr}.cms-section{padding:16px}.hero-image-list{grid-template-columns:1fr 1fr}}
html[data-theme="dark"]{color-scheme:dark;--page:#111827;--text:#e5e9f1;--soft-text:#aab4c3;--muted:#aab4c3;--surface:#1b2535}
html[data-theme="dark"] body{background:var(--page);color:var(--text)}
html[data-theme="dark"] .sidebar,html[data-theme="dark"] .dashboard-topbar,html[data-theme="dark"] .card,html[data-theme="dark"] .cms-section,html[data-theme="dark"] .cms-form,html[data-theme="dark"] .cms-row,html[data-theme="dark"] .overview-card,html[data-theme="dark"] .hero-image-item,html[data-theme="dark"] .login .card{background:#1b2535;border-color:#303c50}
html[data-theme="dark"] .cms-table-wrap{background:#1b2535;border-color:#303c50}
html[data-theme="dark"] .cms-table th,html[data-theme="dark"] .cms-table td{border-color:#303c50}
html[data-theme="dark"] .cms-table th{background:#202b3d;color:#aab4c3}
html[data-theme="dark"] .cms-table tbody tr:hover{background:#202b3d}
html[data-theme="dark"] .cms-table td:first-child{color:#e5e9f1}
html[data-theme="dark"] .cms-table .table-description{color:#aab4c3}
html[data-theme="dark"] .table-status{background:#303648;color:#d0c8e0}
html[data-theme="dark"] .table-status.active{background:#203a31;color:#83d991}
html[data-theme="dark"] .table-status.draft{background:#403721;color:#f0c45f}
html[data-theme="dark"] .sidebar{border-right-color:#303c50}
html[data-theme="dark"] .sidebar-brand,html[data-theme="dark"] .sidebar-nav a,html[data-theme="dark"] .sidebar-bottom a,html[data-theme="dark"] .sidebar-bottom button,html[data-theme="dark"] .card h1,html[data-theme="dark"] .card h2,html[data-theme="dark"] .cms-section h2,html[data-theme="dark"] .cms-row strong{color:#e5e9f1}
html[data-theme="dark"] .sidebar-section,html[data-theme="dark"] .sidebar-bottom,html[data-theme="dark"] .db-status,html[data-theme="dark"] .overview-card small,html[data-theme="dark"] .card p,html[data-theme="dark"] .cms-section>p,html[data-theme="dark"] .cms-row p{color:#aab4c3}
html[data-theme="dark"] .sidebar-bottom{border-top-color:#303c50}
html[data-theme="dark"] .sidebar-nav a:hover,html[data-theme="dark"] .sidebar-bottom a:hover,html[data-theme="dark"] .sidebar-bottom button:hover{background:#2b3045;color:#d4b8ff}
html[data-theme="dark"] .login-shell .brand{color:#e5e9f1}
html[data-theme="dark"] .login-shell .brand span{background:#202b3d;border-color:#3a465b;color:#c5a6ff}
html[data-theme="dark"] .dashboard-topbar{background:rgba(25,34,49,.94);border-bottom-color:#303c50}
html[data-theme="dark"] .dashboard-welcome{background:linear-gradient(110deg,#1b2535 0%,#1b2535 72%,#30284a 72%,#25243a 100%);border-color:#303c50}
html[data-theme="dark"] .dashboard-welcome h1,html[data-theme="dark"] .overview-card strong{color:#f0f2f7}
html[data-theme="dark"] .admin-search,html[data-theme="dark"] .admin-search input,html[data-theme="dark"] .cms-form input[type=text],html[data-theme="dark"] .cms-form input[type=password],html[data-theme="dark"] .cms-form input[type=number],html[data-theme="dark"] .cms-form input[type=datetime-local],html[data-theme="dark"] .cms-form select,html[data-theme="dark"] .cms-form textarea,html[data-theme="dark"] .password-input,html[data-theme="dark"] input[type=file]{background:#121a27;border-color:#3a465b;color:#e5e9f1}
html[data-theme="dark"] .password-toggle{color:#c5a6ff}
html[data-theme="dark"] .password-toggle:hover{background:#30284a}
html[data-theme="dark"] .cms-form label,html[data-theme="dark"] label,html[data-theme="dark"] .crop-count{color:#c3ccda}
html[data-theme="dark"] .cms-actions a,html[data-theme="dark"] .cms-actions button,html[data-theme="dark"] .crop-nav button,html[data-theme="dark"] .topbar-website,html[data-theme="dark"] .login-shell .topbar a,html[data-theme="dark"] .theme-toggle{background:#202b3d;border-color:#3a465b;color:#e5e9f1}
html[data-theme="dark"] .cms-actions button{color:#ffb4b4}
html[data-theme="dark"] .theme-toggle:hover{background:#30284a;border-color:#8c57ef;color:#e5d6ff}
html[data-theme="dark"] .crop-stage{border-color:#3a465b}
html[data-theme="dark"] .preview-empty{border-color:#52657e;color:#aab4c3}
html[data-theme="dark"] .crop-status.error{color:#ffb4b4}
html[data-theme="dark"] .hero-image-item button{background:#3a2428;border-color:#714148;color:#ffc0c0}
html[data-theme="dark"] .overview-icon{background:#30244a;color:#c5a6ff}
html[data-theme="dark"] .overview-card:nth-child(2) .overview-icon{background:#203a31;color:#83d991}
html[data-theme="dark"] .overview-card:nth-child(3) .overview-icon{background:#403721;color:#f0c45f}
html[data-theme="dark"] .overview-card:nth-child(4) .overview-icon{background:#1d3948;color:#75d3ef}
html[data-theme="dark"] .message.info{background:#1a3043;color:#b8def4;border-color:#34546c}
html[data-theme="dark"] .message.success{background:#1c382c;color:#a6e2bf;border-color:#37624a}
html[data-theme="dark"] .message.error{background:#3a2428;color:#ffc0c0;border-color:#714148}
</style>
</head>
<body>
<?php if (!$authenticated): ?>
<div class="shell login-shell">
 <div class="topbar">
  <div class="brand"><span>✦</span><div>SPENDABEN<br><small>Panel Admin</small></div></div>
  <div class="topbar-actions">
   <button class="theme-toggle" type="button" aria-label="Aktifkan tema gelap" aria-pressed="false"><span class="theme-icon" aria-hidden="true">☾</span><span class="theme-label">Gelap</span></button>
   <a href="index.php">← Kembali ke Website</a>
  </div>
 </div>
 <div class="login">
  <div class="card">
   <h1><?php echo $needsSetup ? 'Buat Password Admin' : 'Masuk Admin'; ?></h1>
   <p><?php echo $needsSetup ? 'Atur password pertama kali untuk melindungi panel upload.' : 'Masukkan username dan password akun admin.'; ?></p>
   <?php if ($message): ?><div class="message <?php echo htmlspecialchars($messageType); ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
   <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8'); ?>">
    <?php if ($needsSetup): ?>
     <label for="password">Password baru</label>
     <div class="password-field">
      <input class="password-input" id="password" name="password" type="password" minlength="8" required>
      <button class="password-toggle" type="button" data-target="password" aria-label="Tampilkan password" aria-controls="password" aria-pressed="false">Tampilkan</button>
     </div>
     <label for="password_confirmation">Konfirmasi password</label>
     <div class="password-field">
      <input class="password-input" id="password_confirmation" name="password_confirmation" type="password" minlength="8" required>
      <button class="password-toggle" type="button" data-target="password_confirmation" aria-label="Tampilkan password" aria-controls="password_confirmation" aria-pressed="false">Tampilkan</button>
     </div>
     <button class="submit" name="setup" type="submit">Buat Password &amp; Masuk</button>
    <?php else: ?>
     <label for="username">Username</label>
     <input class="password-input" id="username" name="username" type="text" maxlength="80" autocomplete="username" required>
     <label for="password">Password</label>
     <div class="password-field">
      <input class="password-input" id="password" name="password" type="password" autocomplete="current-password" required>
      <button class="password-toggle" type="button" data-target="password" aria-label="Tampilkan password" aria-controls="password" aria-pressed="false">Tampilkan</button>
     </div>
     <button class="submit" name="login" type="submit">Masuk</button>
    <?php endif; ?>
   </form>
  </div>
 </div>
<?php else: ?>
<div class="admin-layout" id="adminLayout">
 <aside class="sidebar" id="adminSidebar" aria-label="Navigasi admin">
  <a class="sidebar-brand" href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>"><span>✦</span><strong>SPENDABEN</strong></a>
  <div class="sidebar-section">Dashboard</div>
  <nav class="sidebar-nav" aria-label="Menu admin">
   <a class="active" href="#dashboard"><span>⌂</span>Ringkasan</a>
  </nav>
  <div class="sidebar-section">Kelola Website</div>
  <nav class="sidebar-nav" aria-label="Konten website">
   <a href="#panel-logo"><span>✦</span>Logo Sekolah</a>
   <a href="#admin-hero"><span>▧</span>Hero &amp; Galeri</a>
   <a href="#panel-statistics"><span>▥</span>Statistik Sekolah</a>
   <a href="#panel-staff"><span>♙</span>Guru &amp; Tenaga Kependidikan</a>
   <a href="#panel-programs"><span>▤</span>Program Sekolah</a>
   <a href="#panel-news"><span>▣</span>Berita</a>
   <a href="#panel-events"><span>◷</span>Agenda</a>
   <a href="#panel-accounts"><span>♙</span>Akun Admin</a>
  </nav>
  <div class="sidebar-bottom">
   <a href="index.php"><span>↗</span>Lihat Website</a>
   <form method="post">
    <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
    <button name="logout" type="submit"><span>⇥</span>Keluar</button>
   </form>
  </div>
 </aside>
 <button class="sidebar-overlay" id="sidebarOverlay" type="button" aria-label="Tutup menu"></button>
 <div class="dashboard-main">
  <header class="dashboard-topbar">
   <div class="topbar-left">
    <button class="sidebar-toggle" id="sidebarToggle" type="button" aria-label="Buka menu" aria-expanded="false">☰</button>
    <label class="admin-search"><span aria-hidden="true">⌕</span><input id="contentSearch" type="search" placeholder="Cari konten..." aria-label="Cari konten admin"></label>
   </div>
   <div class="topbar-right">
    <span class="db-status">Database aktif</span>
    <button class="theme-toggle" type="button" aria-label="Aktifkan tema gelap" aria-pressed="false"><span class="theme-icon" aria-hidden="true">☾</span><span class="theme-label">Gelap</span></button>
    <a class="topbar-website" href="index.php">Lihat Website ↗</a>
    <span class="admin-avatar" title="Administrator">AD</span>
   </div>
  </header>
  <main class="main-content">
   <div class="shell">
    <?php if ($message): ?><div class="message <?php echo htmlspecialchars($messageType); ?>"><?php echo htmlspecialchars($message); ?></div><?php endif; ?>
    <section class="dashboard-welcome" id="dashboard">
     <div><h1>Selamat datang, Admin! 👋</h1><p>Kelola konten dan tampilan website SMP Negeri 2 Kesamben dari satu tempat.</p></div>
     <a class="welcome-link" href="#admin-hero">Kelola Banner</a>
    </section>
    <section class="overview-grid" aria-label="Ringkasan konten">
     <a class="overview-card" href="#admin-hero"><span class="overview-icon">▧</span><span><small>Banner aktif</small><strong><?php echo (int)$dashboardCounts['heroes']; ?></strong></span></a>
     <a class="overview-card" href="#panel-programs"><span class="overview-icon">▤</span><span><small>Program sekolah</small><strong><?php echo (int)$dashboardCounts['programs']; ?></strong></span></a>
     <a class="overview-card" href="#panel-news"><span class="overview-icon">▣</span><span><small>Berita terbit</small><strong><?php echo (int)$dashboardCounts['news']; ?></strong></span></a>
     <a class="overview-card" href="#panel-events"><span class="overview-icon">◷</span><span><small>Agenda terjadwal</small><strong><?php echo (int)$dashboardCounts['events']; ?></strong></span></a>
    </section>
    <section class="cms-section" id="panel-logo">
     <h2>Logo Sekolah</h2>
     <p>Unggah logo yang akan tampil di sebelah nama SMP Negeri 2 Kesamben pada landing page. Unggah file baru untuk menggantikan logo lama. Format JPG, PNG, atau WebP; maksimal 5 MB.</p>
     <div class="cms-grid">
      <form class="cms-form" method="post" enctype="multipart/form-data" action="#panel-logo">
       <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
       <label for="logo_image">Pilih file logo</label>
       <input id="logo_image" name="logo_image" type="file" accept="image/jpeg,image/png,image/webp" required>
       <button class="submit" name="upload_logo" type="submit">Unggah Logo</button>
      </form>
      <div class="cms-list">
       <div class="cms-row">
        <strong>Logo saat ini</strong>
        <?php if ($currentLogoPath): ?>
         <img class="logo-preview" src="<?php echo $escape($currentLogoPath); ?>" alt="Pratinjau logo sekolah">
        <?php else: ?>
         <span class="logo-placeholder" aria-hidden="true">✦</span>
         <p>Logo bawaan sedang digunakan. Setelah diunggah, logo baru akan menggantikannya.</p>
        <?php endif; ?>
       </div>
      </div>
     </div>
    </section>
   <div class="panel" id="admin-hero">
   <div class="card">
    <h1>Gambar Hero</h1>
    <p>Pilih beberapa foto sekaligus. Crop tiap foto, lalu semuanya akan bergantian di hero. Format JPG, PNG, atau WebP; maksimal 5 MB per file.</p>
    <form method="post" enctype="multipart/form-data">
     <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
     <label for="hero_images">Pilih foto hero (bisa lebih dari satu)</label>
     <input id="hero_images" name="hero_images[]" type="file" accept="image/jpeg,image/png,image/webp" multiple required>
     <div class="crop-editor">
      <p class="crop-help">Atur posisi dan zoom setiap foto secara terpisah. Area crop menggunakan rasio 16:9 agar pas dengan hero.</p>
      <div class="crop-stage" id="cropStage" hidden>
       <img id="cropImage" alt="Pratinjau crop gambar hero" draggable="false">
      </div>
      <div class="crop-nav">
       <button id="previousImage" type="button" disabled>← Sebelumnya</button>
       <span class="crop-count" id="cropCount">Belum ada foto dipilih</span>
       <button id="nextImage" type="button" disabled>Berikutnya →</button>
      </div>
      <div class="crop-controls">
       <label for="cropZoom">Zoom</label>
       <input id="cropZoom" type="range" min="1" max="3" step="0.01" value="1" disabled>
      </div>
      <div class="crop-actions">
       <button class="submit" id="applyCrop" type="button" disabled>Tambahkan crop foto ini</button>
       <span class="crop-help">Output banner: 1920 × 1080 px</span>
      </div>
      <p class="crop-status" id="cropStatus" aria-live="polite">Pilih beberapa gambar untuk mulai mengatur crop.</p>
     </div>
     <button class="submit" id="uploadHero" name="upload" type="submit" disabled>Unggah &amp; Terapkan</button>
    </form>
   </div>
   <div class="card">
    <h2>Pratinjau Slideshow (<?php echo count($currentImages); ?> foto)</h2>
    <p>Landing page menampilkan foto-foto ini bergantian setiap 2 detik.</p>
    <?php if ($currentHero): ?>
     <div class="preview" style="background-image:url('<?php echo $escape($currentHero); ?>')"></div>
    <?php else: ?>
     <div class="preview-empty">Belum ada gambar khusus.<br>Banner menggunakan gambar bawaan.</div>
    <?php endif; ?>
    <?php if ($heroRows): ?>
     <div class="cms-table-wrap hero-image-list">
      <table class="cms-table">
       <thead><tr><th>Foto slideshow</th><th>Aksi</th></tr></thead>
       <tbody>
        <?php foreach ($heroRows as $heroRow): ?>
         <tr>
          <td><img class="hero-table-image" src="<?php echo $escape($heroRow['image_path']); ?>" alt="Foto slideshow hero" loading="lazy"></td>
          <td>
           <form class="cms-actions" method="post" action="#admin-hero" onsubmit="return confirm('Hapus foto ini dari slideshow?')">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo (int)$heroRow['id']; ?>">
            <button name="delete_hero" type="submit">Hapus</button>
           </form>
          </td>
         </tr>
        <?php endforeach; ?>
       </tbody>
      </table>
     </div>
    <?php endif; ?>
   </div>
  </div>
  <section class="cms-section" id="panel-statistics">
   <h2>Kelola Statistik Sekolah</h2>
   <p>Atur jumlah siswa, tenaga kependidikan, alumni, atau statistik lain yang ditampilkan pada landing page. Nilai kosong akan tampil sebagai tanda pisah.</p>
   <div class="cms-grid">
    <form class="cms-form" method="post" action="#panel-statistics">
     <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
     <input type="hidden" name="id" value="<?php echo (int)$statisticToEdit['id']; ?>">
     <label for="statistic_label">Nama statistik</label>
     <input id="statistic_label" name="label" type="text" maxlength="100" value="<?php echo $escape($statisticToEdit['label']); ?>" required>
     <label for="statistic_amount">Jumlah</label>
     <input id="statistic_amount" name="amount" type="number" min="0" step="1" value="<?php echo $statisticToEdit['amount'] === null ? '' : (int)$statisticToEdit['amount']; ?>" placeholder="Isi jumlah aktual">
     <label for="statistic_unit">Satuan (opsional)</label>
     <input id="statistic_unit" name="unit" type="text" maxlength="40" value="<?php echo $escape($statisticToEdit['unit']); ?>" placeholder="contoh: siswa, orang">
     <label for="statistic_order">Urutan tampil</label>
     <input id="statistic_order" name="sort_order" type="number" min="0" value="<?php echo (int)$statisticToEdit['sort_order']; ?>">
     <label class="check"><input name="is_published" type="checkbox" value="1" <?php echo $statisticToEdit['is_published'] ? 'checked' : ''; ?>> Tampilkan di landing page</label>
     <button class="submit" name="save_statistic" type="submit"><?php echo $statisticToEdit['id'] ? 'Simpan Perubahan' : 'Tambah Statistik'; ?></button>
     <?php if ($statisticToEdit['id']): ?><a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>#panel-statistics">Batalkan edit</a><?php endif; ?>
    </form>
    <div class="cms-table-wrap">
     <table class="cms-table">
      <thead><tr><th>Statistik</th><th>Jumlah</th><th>Status</th><th>Aksi</th></tr></thead>
      <tbody>
       <?php foreach ($statisticRows as $statisticRow): ?>
        <tr>
         <td><?php echo $escape($statisticRow['label']); ?></td>
         <td><?php echo $statisticRow['amount'] === null ? 'Belum diisi' : number_format((int)$statisticRow['amount'], 0, ',', '.'); ?><?php if (!empty($statisticRow['unit'])): ?> <?php echo $escape($statisticRow['unit']); ?><?php endif; ?></td>
         <td><span class="table-status <?php echo $statisticRow['is_published'] ? 'active' : ''; ?>"><?php echo $statisticRow['is_published'] ? 'Tampil' : 'Disembunyikan'; ?></span></td>
         <td>
          <div class="cms-actions">
           <a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>?edit_statistic=<?php echo (int)$statisticRow['id']; ?>#panel-statistics">Edit</a>
           <form method="post" action="#panel-statistics" onsubmit="return confirm('Hapus statistik ini?')">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo (int)$statisticRow['id']; ?>">
            <button name="delete_statistic" type="submit">Hapus</button>
           </form>
          </div>
         </td>
        </tr>
       <?php endforeach; ?>
       <?php if (!$statisticRows): ?><tr><td colspan="4">Belum ada statistik sekolah.</td></tr><?php endif; ?>
      </tbody>
     </table>
    </div>
   </div>
  </section>
  <section class="cms-section" id="panel-staff">
   <h2>Kelola Guru &amp; Tenaga Kependidikan</h2>
   <p>Data pada bagian ini langsung digunakan di carousel tim sekolah pada landing page. Foto JPG, PNG, atau WebP maksimal 5 MB.</p>
   <div class="cms-grid">
    <form class="cms-form" method="post" enctype="multipart/form-data" action="#panel-staff">
     <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
     <input type="hidden" name="id" value="<?php echo (int)$staffToEdit['id']; ?>">
     <label for="staff_category">Kategori</label>
     <select id="staff_category" name="category" required>
      <option value="guru" <?php echo $staffToEdit['category'] === 'guru' ? 'selected' : ''; ?>>Guru</option>
      <option value="tenaga_kependidikan" <?php echo $staffToEdit['category'] === 'tenaga_kependidikan' ? 'selected' : ''; ?>>Tenaga Kependidikan</option>
     </select>
     <label for="staff_name">Nama</label>
     <input id="staff_name" name="name" type="text" maxlength="180" value="<?php echo $escape($staffToEdit['name']); ?>" required>
     <label for="staff_position">Jabatan</label>
     <input id="staff_position" name="position" type="text" maxlength="180" value="<?php echo $escape($staffToEdit['position']); ?>" required>
     <label for="staff_detail">Mata pelajaran / tugas (opsional)</label>
     <input id="staff_detail" name="detail" type="text" maxlength="255" value="<?php echo $escape($staffToEdit['detail']); ?>">
     <label for="staff_photo">Foto <?php echo $staffToEdit['id'] ? '(opsional, pilih untuk mengganti)' : ''; ?></label>
     <input id="staff_photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" <?php echo $staffToEdit['id'] ? '' : 'required'; ?>>
     <?php if ($staffToEdit['photo']): ?><p>Foto saat ini:</p><img class="staff-table-image" src="<?php echo $escape($staffToEdit['photo']); ?>" alt="Foto <?php echo $escape($staffToEdit['name']); ?>"><?php endif; ?>
     <label for="staff_order">Urutan tampil pada kategori</label>
     <input id="staff_order" name="sort_order" type="number" min="0" step="1" value="<?php echo (int)$staffToEdit['sort_order']; ?>" required>
     <button class="submit" name="save_staff" type="submit"><?php echo $staffToEdit['id'] ? 'Simpan Perubahan' : 'Tambah Data'; ?></button>
     <?php if ($staffToEdit['id']): ?><a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>#panel-staff">Batalkan edit</a><?php endif; ?>
    </form>
    <div class="cms-table-wrap">
     <table class="cms-table">
      <thead><tr><th>Foto</th><th>Kategori</th><th>Nama &amp; Jabatan</th><th>Mata pelajaran / tugas</th><th>Aksi</th></tr></thead>
      <tbody>
       <?php foreach ($staffRows as $staffRow): ?>
        <tr>
         <td><img class="staff-table-image" src="<?php echo $escape($staffRow['photo']); ?>" alt="Foto <?php echo $escape($staffRow['name']); ?>" loading="lazy"></td>
         <td><?php echo $staffRow['category'] === 'guru' ? 'Guru' : 'Tenaga Kependidikan'; ?></td>
         <td><strong><?php echo $escape($staffRow['name']); ?></strong><br><?php echo $escape($staffRow['position']); ?></td>
         <td><?php echo $escape($staffRow['detail'] ?? '—'); ?></td>
         <td>
          <div class="cms-actions">
           <a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>?edit_staff=<?php echo (int)$staffRow['id']; ?>#panel-staff">Edit</a>
           <form method="post" action="#panel-staff" onsubmit="return confirm('Hapus data staf ini?')">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo (int)$staffRow['id']; ?>">
            <button name="delete_staff" type="submit">Hapus</button>
           </form>
          </div>
         </td>
        </tr>
       <?php endforeach; ?>
       <?php if (!$staffRows): ?><tr><td colspan="5">Belum ada data guru atau tenaga kependidikan.</td></tr><?php endif; ?>
      </tbody>
     </table>
    </div>
   </div>
  </section>
  <section class="cms-section" id="panel-programs">
   <h2>Kelola Program Sekolah</h2>
   <p>Konten ini ditampilkan di bagian Akademik pada landing page.</p>
   <div class="cms-grid">
    <form class="cms-form" method="post" action="#panel-programs">
     <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
     <input type="hidden" name="id" value="<?php echo (int)$programToEdit['id']; ?>">
     <label for="program_title">Nama program</label>
     <input id="program_title" name="title" type="text" maxlength="180" value="<?php echo $escape($programToEdit['title']); ?>" required>
     <label for="program_description">Deskripsi</label>
     <textarea id="program_description" name="description" required><?php echo $escape($programToEdit['description']); ?></textarea>
     <label for="program_icon">Ikon (opsional)</label>
     <input id="program_icon" name="icon" type="text" maxlength="40" value="<?php echo $escape($programToEdit['icon']); ?>">
     <label for="program_order">Urutan tampil</label>
     <input id="program_order" name="sort_order" type="number" min="0" value="<?php echo (int)$programToEdit['sort_order']; ?>">
     <label class="check"><input name="is_published" type="checkbox" value="1" <?php echo $programToEdit['is_published'] ? 'checked' : ''; ?>> Tampilkan di website</label>
     <button class="submit" name="save_program" type="submit"><?php echo $programToEdit['id'] ? 'Simpan Perubahan' : 'Tambah Program'; ?></button>
     <?php if ($programToEdit['id']): ?><a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>#panel-programs">Batalkan edit</a><?php endif; ?>
    </form>
    <div class="cms-table-wrap">
     <table class="cms-table">
      <thead><tr><th>Nama program</th><th>Deskripsi</th><th>Status</th><th>Aksi</th></tr></thead>
      <tbody>
       <?php foreach ($programRows as $programRow): ?>
        <tr>
         <td><?php echo $escape($programRow['title']); ?></td>
         <td class="table-description"><?php echo $escape($programRow['description']); ?></td>
         <td><span class="table-status <?php echo $programRow['is_published'] ? 'active' : 'draft'; ?>"><?php echo $programRow['is_published'] ? 'Tayang' : 'Draft'; ?></span></td>
         <td>
          <div class="cms-actions">
           <a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>?edit_program=<?php echo (int)$programRow['id']; ?>#panel-programs">Edit</a>
           <form method="post" action="#panel-programs" onsubmit="return confirm('Hapus program ini?')">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo (int)$programRow['id']; ?>">
            <button name="delete_program" type="submit">Hapus</button>
           </form>
          </div>
         </td>
        </tr>
       <?php endforeach; ?>
       <?php if (!$programRows): ?><tr><td colspan="4">Belum ada program sekolah.</td></tr><?php endif; ?>
      </tbody>
     </table>
    </div>
   </div>
  </section>
  <section class="cms-section" id="panel-news">
   <h2>Kelola Berita</h2>
   <p>Berita berstatus Terbit akan muncul pada landing page dan memiliki halaman detail.</p>
   <div class="cms-grid">
    <form class="cms-form" method="post" action="#panel-news">
     <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
     <input type="hidden" name="id" value="<?php echo (int)$newsToEdit['id']; ?>">
     <label for="news_title">Judul</label>
     <input id="news_title" name="title" type="text" maxlength="220" value="<?php echo $escape($newsToEdit['title']); ?>" required>
     <label for="news_category">Kategori</label>
     <input id="news_category" name="category" type="text" maxlength="100" value="<?php echo $escape($newsToEdit['category']); ?>" required>
     <label for="news_excerpt">Ringkasan</label>
     <textarea id="news_excerpt" name="excerpt" maxlength="500"><?php echo $escape($newsToEdit['excerpt']); ?></textarea>
     <label for="news_content">Isi berita</label>
     <textarea id="news_content" name="content" required><?php echo $escape($newsToEdit['content']); ?></textarea>
     <label for="news_status">Status</label>
     <select id="news_status" name="status">
      <?php foreach (['draft' => 'Draft', 'published' => 'Terbit', 'archived' => 'Arsip'] as $statusValue => $statusLabel): ?>
       <option value="<?php echo $statusValue; ?>" <?php echo $newsToEdit['status'] === $statusValue ? 'selected' : ''; ?>><?php echo $statusLabel; ?></option>
      <?php endforeach; ?>
     </select>
     <button class="submit" name="save_news" type="submit"><?php echo $newsToEdit['id'] ? 'Simpan Perubahan' : 'Tambah Berita'; ?></button>
     <?php if ($newsToEdit['id']): ?><a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>#panel-news">Batalkan edit</a><?php endif; ?>
    </form>
    <div class="cms-table-wrap">
     <table class="cms-table">
      <thead><tr><th>Judul berita</th><th>Kategori</th><th>Status</th><th>Aksi</th></tr></thead>
      <tbody>
       <?php foreach ($newsRows as $newsRow): ?>
        <tr>
         <td><?php echo $escape($newsRow['title']); ?></td>
         <td><?php echo $escape($newsRow['category']); ?></td>
         <td><span class="table-status <?php echo $newsRow['status'] === 'published' ? 'active' : 'draft'; ?>"><?php echo $newsRow['status'] === 'published' ? 'Terbit' : ($newsRow['status'] === 'archived' ? 'Arsip' : 'Draft'); ?></span></td>
         <td>
          <div class="cms-actions">
           <a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>?edit_news=<?php echo (int)$newsRow['id']; ?>#panel-news">Edit</a>
           <form method="post" action="#panel-news" onsubmit="return confirm('Hapus berita ini?')">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo (int)$newsRow['id']; ?>">
            <button name="delete_news" type="submit">Hapus</button>
           </form>
          </div>
         </td>
        </tr>
       <?php endforeach; ?>
       <?php if (!$newsRows): ?><tr><td colspan="4">Belum ada berita sekolah.</td></tr><?php endif; ?>
      </tbody>
     </table>
    </div>
   </div>
  </section>
  <section class="cms-section" id="panel-events">
   <h2>Kelola Agenda Sekolah</h2>
   <p>Agenda mendatang dengan status Terjadwal akan tampil pada landing page.</p>
   <div class="cms-grid">
    <form class="cms-form" method="post" action="#panel-events">
     <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
     <input type="hidden" name="id" value="<?php echo (int)$eventToEdit['id']; ?>">
     <label for="event_title">Nama agenda</label>
     <input id="event_title" name="title" type="text" maxlength="220" value="<?php echo $escape($eventToEdit['title']); ?>" required>
     <label for="event_description">Deskripsi</label>
     <textarea id="event_description" name="description"><?php echo $escape($eventToEdit['description']); ?></textarea>
     <label for="event_location">Lokasi</label>
     <input id="event_location" name="location" type="text" maxlength="220" value="<?php echo $escape($eventToEdit['location']); ?>">
     <label for="event_starts_at">Waktu mulai</label>
     <input id="event_starts_at" name="starts_at" type="datetime-local" value="<?php echo $escape(str_replace(' ', 'T', substr($eventToEdit['starts_at'], 0, 16))); ?>" required>
     <label for="event_ends_at">Waktu selesai (opsional)</label>
     <input id="event_ends_at" name="ends_at" type="datetime-local" value="<?php echo $escape(str_replace(' ', 'T', substr($eventToEdit['ends_at'], 0, 16))); ?>">
     <label for="event_status">Status</label>
     <select id="event_status" name="status">
      <?php foreach (['scheduled' => 'Terjadwal', 'completed' => 'Selesai', 'cancelled' => 'Dibatalkan'] as $statusValue => $statusLabel): ?>
       <option value="<?php echo $statusValue; ?>" <?php echo $eventToEdit['status'] === $statusValue ? 'selected' : ''; ?>><?php echo $statusLabel; ?></option>
      <?php endforeach; ?>
     </select>
     <button class="submit" name="save_event" type="submit"><?php echo $eventToEdit['id'] ? 'Simpan Perubahan' : 'Tambah Agenda'; ?></button>
     <?php if ($eventToEdit['id']): ?><a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>#panel-events">Batalkan edit</a><?php endif; ?>
    </form>
    <div class="cms-table-wrap">
     <table class="cms-table">
      <thead><tr><th>Nama agenda</th><th>Waktu &amp; lokasi</th><th>Status</th><th>Aksi</th></tr></thead>
      <tbody>
       <?php foreach ($eventRows as $eventRow): ?>
        <tr>
         <td><?php echo $escape($eventRow['title']); ?></td>
         <td><?php echo $escape(date('d M Y H:i', strtotime($eventRow['starts_at']))); ?><?php if ($eventRow['location']): ?><br><?php echo $escape($eventRow['location']); ?><?php endif; ?></td>
         <td><span class="table-status <?php echo $eventRow['status'] === 'scheduled' ? 'active' : 'draft'; ?>"><?php echo $eventRow['status'] === 'scheduled' ? 'Terjadwal' : ($eventRow['status'] === 'completed' ? 'Selesai' : 'Dibatalkan'); ?></span></td>
         <td>
          <div class="cms-actions">
           <a href="<?php echo $escape(SPENDABEN_ADMIN_URL); ?>?edit_event=<?php echo (int)$eventRow['id']; ?>#panel-events">Edit</a>
           <form method="post" action="#panel-events" onsubmit="return confirm('Hapus agenda ini?')">
            <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
            <input type="hidden" name="id" value="<?php echo (int)$eventRow['id']; ?>">
            <button name="delete_event" type="submit">Hapus</button>
           </form>
          </div>
         </td>
        </tr>
       <?php endforeach; ?>
       <?php if (!$eventRows): ?><tr><td colspan="4">Belum ada agenda.</td></tr><?php endif; ?>
      </tbody>
     </table>
    </div>
   </div>
  </section>
  <section class="cms-section" id="panel-accounts">
   <h2>Kelola Akun Admin</h2>
   <p>Setiap akun admin memiliki akses penuh untuk mengelola website.</p>
   <div class="cms-grid">
    <form class="cms-form" method="post" action="#panel-accounts">
     <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
     <h3>Ganti password Anda</h3>
     <label for="current_password">Password saat ini</label>
     <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
     <label for="new_password">Password baru</label>
     <input id="new_password" name="new_password" type="password" minlength="8" autocomplete="new-password" required>
     <label for="new_password_confirmation">Konfirmasi password baru</label>
     <input id="new_password_confirmation" name="new_password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
     <button class="submit" name="change_password" type="submit">Perbarui Password</button>
    </form>
    <form class="cms-form" method="post" action="#panel-accounts">
     <input type="hidden" name="csrf_token" value="<?php echo $escape($csrfToken); ?>">
     <h3>Tambah akun admin</h3>
     <label for="new_username">Username</label>
     <input id="new_username" name="new_username" type="text" minlength="3" maxlength="80" pattern="[A-Za-z0-9._\-]{3,80}" autocomplete="off" required>
     <label for="new_admin_password">Password awal</label>
     <input id="new_admin_password" name="new_admin_password" type="password" minlength="8" autocomplete="new-password" required>
     <label for="new_admin_password_confirmation">Konfirmasi password awal</label>
     <input id="new_admin_password_confirmation" name="new_admin_password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
     <button class="submit" name="create_admin" type="submit">Tambah Admin</button>
    </form>
   </div>
   <h3>Daftar akun</h3>
   <div class="cms-table-wrap">
    <table class="cms-table">
     <thead><tr><th>Username</th><th>Dibuat</th><th>Status</th></tr></thead>
     <tbody>
      <?php foreach ($adminUsers as $adminAccount): ?>
       <tr>
        <td><?php echo $escape($adminAccount['username']); ?></td>
        <td><?php echo $escape(date('d M Y', strtotime($adminAccount['created_at']))); ?></td>
        <td><?php if ((int)$adminAccount['id'] === (int)$currentAdminUser['id']): ?><span class="table-status active">Akun Anda</span><?php else: ?><span class="table-status">Admin</span><?php endif; ?></td>
       </tr>
      <?php endforeach; ?>
     </tbody>
    </table>
   </div>
  </section>
   </div>
  </main>
 </div>
</div>
<?php endif; ?>
<script>
(() => {
 document.querySelectorAll(".password-toggle").forEach((button) => {
  const input = document.getElementById(button.dataset.target);
  if (!input) return;
  button.addEventListener("click", () => {
   const reveal = input.type === "password";
   input.type = reveal ? "text" : "password";
   button.textContent = reveal ? "Sembunyikan" : "Tampilkan";
   button.setAttribute("aria-label", reveal ? "Sembunyikan password" : "Tampilkan password");
   button.setAttribute("aria-pressed", String(reveal));
  });
 });

 const themeButtons = document.querySelectorAll(".theme-toggle");
 const applyTheme = (theme) => {
  const isDark = theme === "dark";
  document.documentElement.dataset.theme = isDark ? "dark" : "light";
  themeButtons.forEach((button) => {
   button.setAttribute("aria-pressed", String(isDark));
   button.setAttribute("aria-label", isDark ? "Aktifkan tema terang" : "Aktifkan tema gelap");
   button.querySelector(".theme-icon").textContent = isDark ? "☀" : "☾";
   button.querySelector(".theme-label").textContent = isDark ? "Terang" : "Gelap";
  });
 };
 applyTheme(document.documentElement.dataset.theme === "dark" ? "dark" : "light");
 themeButtons.forEach((button) => button.addEventListener("click", () => {
  const theme = document.documentElement.dataset.theme === "dark" ? "light" : "dark";
  applyTheme(theme);
  localStorage.setItem("spendaben-theme", theme);
 }));
 window.addEventListener("storage", (event) => {
  if (event.key === "spendaben-theme") applyTheme(event.newValue === "dark" ? "dark" : "light");
 });

 const layout = document.querySelector("#adminLayout");
 const sidebarToggle = document.querySelector("#sidebarToggle");
 const sidebarOverlay = document.querySelector("#sidebarOverlay");
 const contentSearch = document.querySelector("#contentSearch");

 if (layout && sidebarToggle && sidebarOverlay) {
  const navLinks = Array.from(layout.querySelectorAll(".sidebar-nav a"));
  const menuPanels = Array.from(layout.querySelectorAll(".main-content .cms-section, .main-content #admin-hero"));
  const dashboard = layout.querySelector("#dashboard");
  const overview = layout.querySelector(".overview-grid");
  const searchableItems = layout.querySelectorAll(".cms-row, .cms-table tbody tr");
  const activateCurrentLink = () => {
   const currentLink = navLinks.find((link) => link.hash === window.location.hash);
   const activeHash = currentLink ? currentLink.hash : "#dashboard";
   const activeId = activeHash.slice(1);
   if (!currentLink && window.location.hash !== activeHash) {
    window.history.replaceState(null, "", `${window.location.pathname}${window.location.search}${activeHash}`);
   }
   navLinks.forEach((link) => link.classList.toggle("active", link.hash === activeHash));
   menuPanels.forEach((panel) => {
    panel.hidden = panel.id !== activeId;
   });
   if (dashboard) dashboard.hidden = activeId !== "dashboard";
   if (overview) overview.hidden = activeId !== "dashboard";
   if (contentSearch) contentSearch.value = "";
   searchableItems.forEach((item) => {
    item.hidden = false;
   });
   const activePanel = menuPanels.find((panel) => panel.id === activeId) || dashboard;
   if (activePanel) activePanel.scrollIntoView({ block: "start" });
  };
  const closeSidebar = () => {
   layout.classList.remove("sidebar-open");
   sidebarToggle.setAttribute("aria-expanded", "false");
  };
  sidebarToggle.addEventListener("click", () => {
   const isOpen = layout.classList.toggle("sidebar-open");
   sidebarToggle.setAttribute("aria-expanded", String(isOpen));
  });
  sidebarOverlay.addEventListener("click", closeSidebar);
  navLinks.forEach((link) => {
   link.addEventListener("click", closeSidebar);
  });
  window.addEventListener("hashchange", activateCurrentLink);
  activateCurrentLink();
  if (contentSearch) {
   contentSearch.addEventListener("input", () => {
    const query = contentSearch.value.trim().toLocaleLowerCase();
    const activePanel = menuPanels.find((panel) => !panel.hidden);
    const activeItems = activePanel
     ? activePanel.querySelectorAll(".cms-row, .cms-table tbody tr")
     : [];
    activeItems.forEach((item) => {
     item.hidden = query !== "" && !item.textContent.toLocaleLowerCase().includes(query);
    });
   });
  }
 }

 const fileInput = document.querySelector("#hero_images");
 const stage = document.querySelector("#cropStage");
 const image = document.querySelector("#cropImage");
 const zoomInput = document.querySelector("#cropZoom");
 const applyButton = document.querySelector("#applyCrop");
 const uploadButton = document.querySelector("#uploadHero");
 const status = document.querySelector("#cropStatus");
 const countLabel = document.querySelector("#cropCount");
 const previousButton = document.querySelector("#previousImage");
 const nextButton = document.querySelector("#nextImage");
 const form = fileInput && fileInput.form;

 if (!fileInput || !stage || !image || !zoomInput || !applyButton || !uploadButton || !status || !countLabel || !previousButton || !nextButton || !form) return;

 let imageUrl = "";
 let selectedFiles = [];
 let croppedFiles = [];
 let cropStates = [];
 let currentIndex = 0;
 let scale = 1;
 let offsetX = 0;
 let offsetY = 0;
 let dragging = false;
 let previousX = 0;
 let previousY = 0;

 const setStatus = (text, isError) => {
  status.textContent = text;
  status.classList.toggle("error", Boolean(isError));
 };

 const saveCropState = () => {
  if (!image.naturalWidth || !image.clientWidth || !image.clientHeight) return;
  cropStates[currentIndex] = {
   zoom: Number(zoomInput.value),
   centerX: (stage.clientWidth / 2 - offsetX) / image.clientWidth,
   centerY: (stage.clientHeight / 2 - offsetY) / image.clientHeight
  };
 };

 const updateProgress = () => {
  const completed = croppedFiles.filter(Boolean).length;
  countLabel.textContent = selectedFiles.length
   ? `Foto ${currentIndex + 1} dari ${selectedFiles.length} · ${completed} sudah di-crop`
   : "Belum ada foto dipilih";
  previousButton.disabled = selectedFiles.length < 2 || currentIndex === 0;
  nextButton.disabled = selectedFiles.length < 2 || currentIndex === selectedFiles.length - 1;
  applyButton.textContent = croppedFiles[currentIndex] ? "Perbarui crop foto ini" : "Tambahkan crop foto ini";

  const allCropped = selectedFiles.length > 0 && completed === selectedFiles.length;
  uploadButton.disabled = !allCropped;
  if (allCropped) {
   try {
    const transfer = new DataTransfer();
    croppedFiles.forEach((file) => transfer.items.add(file));
    fileInput.files = transfer.files;
   } catch (error) {
    uploadButton.disabled = true;
    setStatus("Browser tidak mendukung pengiriman banyak file hasil crop.", true);
   }
  }
 };

 const clampOffsets = () => {
  const width = image.clientWidth;
  const height = image.clientHeight;
  offsetX = Math.min(0, Math.max(stage.clientWidth - width, offsetX));
  offsetY = Math.min(0, Math.max(stage.clientHeight - height, offsetY));
 };

 const renderImage = (center) => {
  if (!image.naturalWidth || !stage.clientWidth || !stage.clientHeight) return;
  const savedState = cropStates[currentIndex];
  const oldCenterX = savedState ? savedState.centerX : 0.5;
  const oldCenterY = savedState ? savedState.centerY : 0.5;
  scale = Math.max(stage.clientWidth / image.naturalWidth, stage.clientHeight / image.naturalHeight) * Number(zoomInput.value);
  image.style.width = `${image.naturalWidth * scale}px`;
  image.style.height = `${image.naturalHeight * scale}px`;
  offsetX = center ? stage.clientWidth / 2 - oldCenterX * image.clientWidth : (stage.clientWidth - image.clientWidth) / 2;
  offsetY = center ? stage.clientHeight / 2 - oldCenterY * image.clientHeight : (stage.clientHeight - image.clientHeight) / 2;
  clampOffsets();
  image.style.left = `${offsetX}px`;
  image.style.top = `${offsetY}px`;
 };

 const showImage = (index) => {
  if (!selectedFiles[index]) return;
  currentIndex = index;
  if (imageUrl) URL.revokeObjectURL(imageUrl);
  stage.hidden = false;
  applyButton.disabled = true;
  zoomInput.disabled = true;
  imageUrl = URL.createObjectURL(selectedFiles[index]);
  image.onload = () => {
   zoomInput.disabled = false;
   applyButton.disabled = false;
   zoomInput.value = String(cropStates[currentIndex] ? cropStates[currentIndex].zoom : 1);
   renderImage(Boolean(cropStates[currentIndex]));
   updateProgress();
   setStatus(`Atur foto ${currentIndex + 1}, lalu tambahkan crop.`, false);
  };
  image.onerror = () => {
   setStatus("Salah satu gambar tidak dapat dibuka. Pilih file gambar lain.", true);
  };
  image.src = imageUrl;
 };

 fileInput.addEventListener("change", () => {
  selectedFiles = Array.from(fileInput.files || []);
  croppedFiles = new Array(selectedFiles.length).fill(null);
  cropStates = new Array(selectedFiles.length).fill(null);
  currentIndex = 0;
  applyButton.disabled = true;
  zoomInput.disabled = true;
  uploadButton.disabled = true;
  if (selectedFiles.length === 0) {
   stage.hidden = true;
   updateProgress();
   setStatus("Pilih beberapa gambar untuk mulai mengatur crop.", false);
   return;
  }
  updateProgress();
  showImage(0);
 });

 zoomInput.addEventListener("input", () => {
  croppedFiles[currentIndex] = null;
  renderImage(true);
  saveCropState();
  updateProgress();
 });

 stage.addEventListener("pointerdown", (event) => {
  if (!image.naturalWidth) return;
  dragging = true;
  previousX = event.clientX;
  previousY = event.clientY;
  stage.classList.add("dragging");
  stage.setPointerCapture(event.pointerId);
 });

 stage.addEventListener("pointermove", (event) => {
  if (!dragging) return;
  offsetX += event.clientX - previousX;
  offsetY += event.clientY - previousY;
  previousX = event.clientX;
  previousY = event.clientY;
  clampOffsets();
  image.style.left = `${offsetX}px`;
  image.style.top = `${offsetY}px`;
  croppedFiles[currentIndex] = null;
  saveCropState();
  updateProgress();
 });

 const stopDragging = () => {
  dragging = false;
  stage.classList.remove("dragging");
 };
 stage.addEventListener("pointerup", stopDragging);
 stage.addEventListener("pointercancel", stopDragging);

 previousButton.addEventListener("click", () => {
  if (currentIndex > 0) showImage(currentIndex - 1);
 });

 nextButton.addEventListener("click", () => {
  if (currentIndex < selectedFiles.length - 1) showImage(currentIndex + 1);
 });

 applyButton.addEventListener("click", () => {
  if (!image.naturalWidth || !image.naturalHeight) {
   setStatus("Pilih gambar yang valid terlebih dahulu.", true);
   return;
  }

  const cropWidth = stage.clientWidth / scale;
  const cropHeight = stage.clientHeight / scale;
  const sourceX = Math.min(image.naturalWidth - cropWidth, Math.max(0, -offsetX / scale));
  const sourceY = Math.min(image.naturalHeight - cropHeight, Math.max(0, -offsetY / scale));
  const canvas = document.createElement("canvas");
  canvas.width = 1920;
  canvas.height = 1080;
  const context = canvas.getContext("2d");
  if (!context) {
   setStatus("Browser tidak dapat memproses gambar ini.", true);
   return;
  }

  applyButton.disabled = true;
  context.drawImage(image, sourceX, sourceY, cropWidth, cropHeight, 0, 0, canvas.width, canvas.height);
  canvas.toBlob((blob) => {
   if (!blob) {
    applyButton.disabled = false;
    setStatus("Hasil crop gagal dibuat. Coba pilih gambar lain.", true);
    return;
   }
   try {
    croppedFiles[currentIndex] = new File([blob], `hero-crop-${currentIndex + 1}-${Date.now()}.jpg`, { type: "image/jpeg" });
    saveCropState();
    updateProgress();
    applyButton.disabled = false;
    const nextUncropped = croppedFiles.findIndex((file) => !file);
    if (nextUncropped !== -1) {
     setStatus(`Crop foto ${currentIndex + 1} tersimpan. Lanjutkan ke foto berikutnya.`, false);
     showImage(nextUncropped);
    } else {
     setStatus("Semua crop siap. Tekan Unggah & Terapkan untuk menambahkan slideshow.", false);
    }
   } catch (error) {
    applyButton.disabled = false;
    setStatus("Browser tidak mendukung pengiriman hasil crop. Coba browser lain.", true);
   }
  }, "image/jpeg", 0.9);
 });

 form.addEventListener("submit", (event) => {
  if (croppedFiles.length === 0 || croppedFiles.some((file) => !file)) {
   event.preventDefault();
   setStatus("Crop setiap foto terlebih dahulu sebelum mengunggah.", true);
  }
 });

 window.addEventListener("resize", () => {
  renderImage(true);
  saveCropState();
 });
})();
</script>
</body>
</html>
