-- Brother Fitness: script completo para o banco do Hostinger (MySQL 8 / MariaDB)
-- Rode inteiro de uma vez. Pode rodar de novo: usa CREATE TABLE IF NOT EXISTS.
SET NAMES utf8mb4;

-- Brother Fitness: esquema MySQL (MariaDB 10.6+ / MySQL 8+).
CREATE TABLE IF NOT EXISTS plans (
  id            CHAR(36) PRIMARY KEY,
  name          VARCHAR(120) NOT NULL,
  price_cents   INT UNSIGNED NOT NULL,
  duration_days INT UNSIGNED NOT NULL,
  active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS students (
  id          CHAR(36) PRIMARY KEY,
  name        VARCHAR(160) NOT NULL,
  cpf         VARCHAR(14) NULL UNIQUE,
  email       VARCHAR(190) NULL,
  phone       VARCHAR(30) NULL,
  active      TINYINT(1) NOT NULL DEFAULT 1,
  created_at  DATETIME NOT NULL,
  updated_at  DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login do gestor (admin) e do aluno (student).
CREATE TABLE IF NOT EXISTS users (
  id            CHAR(36) PRIMARY KEY,
  email         VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','student') NOT NULL,
  student_id    CHAR(36) NULL,
  active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at    DATETIME NOT NULL,
  CONSTRAINT fk_users_student FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS memberships (
  id            CHAR(36) PRIMARY KEY,
  student_id    CHAR(36) NOT NULL,
  plan_id       CHAR(36) NOT NULL,
  start_date    DATE NOT NULL,
  end_date      DATE NOT NULL,
  cancelled     TINYINT(1) NOT NULL DEFAULT 0,
  manual_block  TINYINT(1) NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL,
  updated_at    DATETIME NOT NULL,
  INDEX idx_memberships_student (student_id),
  CONSTRAINT fk_m_student FOREIGN KEY (student_id) REFERENCES students(id),
  CONSTRAINT fk_m_plan FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS payments (
  id             CHAR(36) PRIMARY KEY,
  membership_id  CHAR(36) NOT NULL,
  amount_cents   INT UNSIGNED NOT NULL,
  due_date       DATE NOT NULL,
  paid_at        DATETIME NULL,
  method         VARCHAR(40) NULL,
  updated_at     DATETIME NOT NULL,
  INDEX idx_payments_membership (membership_id),
  CONSTRAINT fk_p_membership FOREIGN KEY (membership_id) REFERENCES memberships(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Logs de acesso vindos da catraca (preenchidos pela recepção via sincronização).
CREATE TABLE IF NOT EXISTS access_events (
  id              CHAR(36) PRIMARY KEY,
  device_id       VARCHAR(64) NOT NULL,
  device_event_id VARCHAR(64) NOT NULL,
  student_id      CHAR(36) NULL,
  occurred_at     DATETIME NOT NULL,
  granted         TINYINT(1) NOT NULL,
  reason          VARCHAR(60) NULL,
  UNIQUE KEY uq_device_event (device_id, device_event_id),
  INDEX idx_access_student (student_id, occurred_at),
  CONSTRAINT fk_a_student FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Planos iniciais (edite valores e nomes depois, no painel em Planos)
INSERT IGNORE INTO plans (id, name, price_cents, duration_days, active, created_at) VALUES
  ('11111111-0000-4000-8000-000000000001', 'Mensal',      9900,  30, 1, NOW()),
  ('11111111-0000-4000-8000-000000000002', 'Trimestral', 26900,  90, 1, NOW()),
  ('11111111-0000-4000-8000-000000000003', 'Anual',      89900, 365, 1, NOW());

-- Gestor (admin). Antes de rodar, troque SENHA_HASH pelo hash gerado com:
--   php -r "echo password_hash('SUA_SENHA_FORTE', PASSWORD_DEFAULT), PHP_EOL;"
INSERT IGNORE INTO users (id, email, password_hash, role, student_id, active, created_at) VALUES
  ('22222222-0000-4000-8000-000000000001', 'gestor@brotherfitness.com.br', 'SENHA_HASH', 'admin', NULL, 1, NOW());
