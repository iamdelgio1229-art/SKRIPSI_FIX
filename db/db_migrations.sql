-- MySQL schema untuk Sistem Penilaian Karyawan – SAW

-- 1) Users
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  role ENUM('admin','supervisor','karyawan') NOT NULL,
  jobdesk VARCHAR(255) DEFAULT NULL,
  phone VARCHAR(30) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_users_role ON users(role);
CREATE UNIQUE INDEX idx_users_phone ON users(phone);

-- 2) Settings (lokasi, radius, jam kerja, bobot lembur/absensi, kebijakan)
CREATE TABLE settings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  office_lat DECIMAL(10,7) DEFAULT NULL,
  office_lng DECIMAL(10,7) DEFAULT NULL,
  attendance_radius_m INT DEFAULT 100,
  jam_masuk TIME DEFAULT '08:00:00',
  jam_pulang TIME DEFAULT '17:00:00',
  batas_telat_menit INT DEFAULT 15,
  min_remaining_minutes_for_checkin INT DEFAULT 240, -- jika sisa waktu kerja < ini, check-in dianggap alpa
  lembur_min_jam DECIMAL(5,2) DEFAULT 1.00,
  lembur_bobot_per_jam DECIMAL(8,4) DEFAULT 0.00,  -- jika ingin dipakai sebagai komponen otomatis SAW
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed satu baris default settings
INSERT INTO settings (office_lat, office_lng, attendance_radius_m) VALUES ( -6.2000000, 106.8166667, 100 );

-- 3) Kriteria SAW
-- type: 'benefit' atau 'cost'
-- source: 'supervisor' atau 'auto'
CREATE TABLE criteria (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL,
  name VARCHAR(100) NOT NULL,
  type ENUM('benefit','cost') NOT NULL,
  source ENUM('supervisor','auto') NOT NULL,
  weight DECIMAL(8,4) NOT NULL DEFAULT 0.0, -- total bobot seluruh kriteria tidak wajib 1, tapi disarankan
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE UNIQUE INDEX idx_criteria_code ON criteria(code);

-- Seed kriteria contoh (Admin dapat edit di UI):
INSERT INTO criteria (code, name, type, source, weight) VALUES
('DIS','Disiplin','benefit','supervisor',0.15),
('TJP','Tanggung Jawab','benefit','supervisor',0.15),
('PRD','Produktivitas','benefit','supervisor',0.15),
('KJS','Kerjasama','benefit','supervisor',0.15),
('SOP','Kepatuhan SOP','benefit','supervisor',0.15),
('KHD','Kehadiran (hari hadir)','benefit','auto',0.15),
('TLT','Keterlambatan (hari telat)','cost','auto',0.05),
('LBR','Lembur (jam)','benefit','auto',0.05);

-- 4) Skala Penilaian Supervisor (konversi kategori -> nilai)
-- Sangat Baik=50, Baik=40, Cukup=30, Kurang=20, Gagal=10
CREATE TABLE rating_scale (
  id INT AUTO_INCREMENT PRIMARY KEY,
  label VARCHAR(50) NOT NULL,
  score INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO rating_scale (label, score) VALUES
('Sangat Baik',50),('Baik',40),('Cukup',30),('Kurang',20),('Gagal',10);

-- 5) Penilaian Supervisor per periode (YYYY-MM)
CREATE TABLE supervisor_ratings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  period CHAR(7) NOT NULL, -- 'YYYY-MM'
  employee_id INT NOT NULL,
  supervisor_id INT NOT NULL,
  criterion_id INT NOT NULL,
  score INT NOT NULL, -- 10..50
  notes VARCHAR(255) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sr_employee FOREIGN KEY (employee_id) REFERENCES users(id),
  CONSTRAINT fk_sr_supervisor FOREIGN KEY (supervisor_id) REFERENCES users(id),
  CONSTRAINT fk_sr_criterion FOREIGN KEY (criterion_id) REFERENCES criteria(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_sr_period_employee ON supervisor_ratings(period, employee_id);

-- 6) Absensi
-- status masuk/pulang disimpan terpisah agar fleksibel
CREATE TABLE attendance (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  tanggal DATE NOT NULL,
  checkin_time DATETIME DEFAULT NULL,
  checkin_lat DECIMAL(10,7) DEFAULT NULL,
  checkin_lng DECIMAL(10,7) DEFAULT NULL,
  checkin_status ENUM('ONTIME','LATE','ALPA','NA') DEFAULT 'NA',
  checkout_time DATETIME DEFAULT NULL,
  checkout_lat DECIMAL(10,7) DEFAULT NULL,
  checkout_lng DECIMAL(10,7) DEFAULT NULL,
  checkout_status ENUM('OK','FORGOT','NA') DEFAULT 'NA',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_att_user FOREIGN KEY (user_id) REFERENCES users(id),
  UNIQUE KEY uniq_user_tanggal (user_id, tanggal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7) Lembur (ajuan)
CREATE TABLE overtime_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  start_time DATETIME NOT NULL,
  end_time DATETIME NOT NULL,
  status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  approved_by INT DEFAULT NULL,
  approved_at DATETIME DEFAULT NULL,
  reason VARCHAR(255) DEFAULT NULL,
  total_hours DECIMAL(6,2) DEFAULT 0.00, -- diisi saat approved
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ov_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_ov_approver FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_ov_user_status ON overtime_requests(user_id, status);

-- 8) Ijin/Cuti
CREATE TABLE leave_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  type ENUM('SAKIT','CUTI','LAINNYA') NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  status ENUM('PENDING','APPROVED','REJECTED') NOT NULL DEFAULT 'PENDING',
  approved_by INT DEFAULT NULL,
  approved_at DATETIME DEFAULT NULL,
  notes VARCHAR(255) DEFAULT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_lv_user FOREIGN KEY (user_id) REFERENCES users(id),
  CONSTRAINT fk_lv_approver FOREIGN KEY (approved_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9) Hasil SAW per periode
CREATE TABLE saw_results (
  id INT AUTO_INCREMENT PRIMARY KEY,
  period CHAR(7) NOT NULL, -- 'YYYY-MM'
  employee_id INT NOT NULL,
  score DECIMAL(12,6) NOT NULL,
  rank INT NOT NULL,
  is_best TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_saw_user FOREIGN KEY (employee_id) REFERENCES users(id),
  UNIQUE KEY uniq_saw_period_employee (period, employee_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX idx_saw_period_rank ON saw_results(period, rank);