-- Pilih database yang sudah dibuat di cPanel/phpMyAdmin sebelum mengimpor file ini.
-- File ini tidak menjalankan CREATE DATABASE atau USE agar cocok untuk shared hosting.

CREATE TABLE IF NOT EXISTS admin_users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(80) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_admin_users_username (username)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS hero_banners (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  image_path VARCHAR(500) NOT NULL,
  alt_text VARCHAR(255) NOT NULL DEFAULT 'Banner sekolah',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  uploaded_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_hero_banners_active_created (is_active, created_at),
  CONSTRAINT fk_hero_banners_admin
    FOREIGN KEY (uploaded_by) REFERENCES admin_users (id)
    ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_programs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(180) NOT NULL,
  slug VARCHAR(200) NOT NULL,
  description TEXT NOT NULL,
  icon VARCHAR(40) DEFAULT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_school_programs_slug (slug),
  KEY idx_school_programs_published_order (is_published, sort_order)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_news (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(220) NOT NULL,
  slug VARCHAR(240) NOT NULL,
  category VARCHAR(100) NOT NULL DEFAULT 'Informasi',
  excerpt VARCHAR(500) DEFAULT NULL,
  content MEDIUMTEXT NOT NULL,
  image_path VARCHAR(500) DEFAULT NULL,
  status ENUM('draft', 'published', 'archived') NOT NULL DEFAULT 'draft',
  published_at DATETIME DEFAULT NULL,
  author_id BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_school_news_slug (slug),
  KEY idx_school_news_status_published (status, published_at),
  CONSTRAINT fk_school_news_author
    FOREIGN KEY (author_id) REFERENCES admin_users (id)
    ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  title VARCHAR(220) NOT NULL,
  description TEXT DEFAULT NULL,
  location VARCHAR(220) DEFAULT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME DEFAULT NULL,
  status ENUM('scheduled', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_school_events_starts_status (starts_at, status),
  CONSTRAINT fk_school_events_admin
    FOREIGN KEY (created_by) REFERENCES admin_users (id)
    ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_statistics (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  label VARCHAR(100) NOT NULL,
  amount BIGINT UNSIGNED DEFAULT NULL,
  unit VARCHAR(40) DEFAULT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_school_statistics_published_order (is_published, sort_order, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_staff (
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
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_staff_migrations (
  migration_key VARCHAR(80) NOT NULL,
  applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (migration_key)
) ENGINE=InnoDB;

INSERT INTO school_statistics (label, amount, unit, sort_order)
SELECT 'Jumlah Siswa', NULL, 'siswa', 1
WHERE NOT EXISTS (SELECT 1 FROM school_statistics WHERE label = 'Jumlah Siswa');

INSERT INTO school_statistics (label, amount, unit, sort_order)
SELECT 'Jumlah Tenaga Kependidikan', NULL, 'orang', 2
WHERE NOT EXISTS (SELECT 1 FROM school_statistics WHERE label = 'Jumlah Tenaga Kependidikan');

INSERT INTO school_statistics (label, amount, unit, sort_order)
SELECT 'Jumlah Alumni', NULL, 'alumni', 3
WHERE NOT EXISTS (SELECT 1 FROM school_statistics WHERE label = 'Jumlah Alumni');

INSERT IGNORE INTO school_programs (title, slug, description, icon, sort_order) VALUES
  ('Akademik & Literasi', 'akademik-literasi', 'Menguatkan kemampuan berpikir kritis, budaya membaca, numerasi, dan rasa ingin tahu.', 'academic', 1),
  ('Ekstrakurikuler', 'ekstrakurikuler', 'Ruang mengembangkan minat dan bakat melalui Pramuka, Paskibra, seni, olahraga, dan kegiatan lainnya.', 'activity', 2),
  ('Karakter & Keagamaan', 'karakter-keagamaan', 'Membiasakan sikap santun, disiplin, toleransi, kepedulian, dan penguatan nilai keagamaan.', 'heart', 3),
  ('Teknologi & Inovasi', 'teknologi-inovasi', 'Mendorong kecakapan digital dan pemanfaatan teknologi secara kreatif serta bertanggung jawab.', 'technology', 4),
  ('Sekolah Ramah Anak', 'sekolah-ramah-anak', 'Membangun lingkungan aman, nyaman, bebas perundungan, dan menghargai keberagaman.', 'leaf', 5),
  ('Prestasi & Kepemimpinan', 'prestasi-kepemimpinan', 'Memberi kesempatan murid untuk berkompetisi, berkolaborasi, dan belajar menjadi pemimpin.', 'star', 6);

INSERT IGNORE INTO school_news (title, slug, category, excerpt, content, status, published_at) VALUES
  ('Bergerak bersama, wujudkan lingkungan sekolah bebas perundungan.', 'sekolah-bebas-perundungan', 'KEGIATAN SEKOLAH', 'Kegiatan positif yang menumbuhkan kepedulian, kebersamaan, dan rasa saling menghargai.', 'Kegiatan positif yang menumbuhkan kepedulian, kebersamaan, dan rasa saling menghargai.', 'published', NOW()),
  ('Terus berkarya dan berani berprestasi.', 'murid-berani-berprestasi', 'PRESTASI MURID', 'Apresiasi untuk semangat belajar dan potensi terbaik seluruh murid.', 'Apresiasi untuk semangat belajar dan potensi terbaik seluruh murid.', 'published', NOW()),
  ('Informasi dan agenda sekolah.', 'informasi-agenda-sekolah', 'INFORMASI', 'Pantau pengumuman, agenda, dan informasi layanan sekolah melalui kanal resmi.', 'Pantau pengumuman, agenda, dan informasi layanan sekolah melalui kanal resmi.', 'published', NOW());

INSERT IGNORE INTO school_news (title, slug, category, excerpt, content, image_path, status, published_at) VALUES
  ('Pelantikan dan Sertijab OSIS & MPK', 'pelantikan-sertijab-osis-mpk', 'KEGIATAN SEKOLAH', 'Pelantikan dan serah terima jabatan OSIS dan MPK periode 2026/2027 menjadi awal kepengurusan baru yang siap berkolaborasi dan mengabdi.', 'SMP Negeri 2 Kesamben menyelenggarakan pelantikan dan serah terima jabatan OSIS dan MPK periode 2026/2027. Kegiatan ini menandai dimulainya tanggung jawab pengurus baru untuk bekerja sama, mengembangkan kepemimpinan, dan berkontribusi bagi lingkungan sekolah. Semoga kepengurusan baru dapat menjalankan amanah dengan penuh tanggung jawab serta mengajak seluruh murid membangun kegiatan sekolah yang positif.', 'assets/source-school/osis-mpk.jpg', 'published', '2026-09-30 00:00:00');
