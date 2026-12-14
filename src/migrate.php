<?php
declare(strict_types=1);

/**
 * Atualiza o banco sozinho: cada versão roda uma única vez e fica registrada em settings.schema_version.
 * Assim o dono não precisa rodar SQL no phpMyAdmin a cada atualização do sistema.
 */

const SCHEMA_VERSION = 3;

function column_exists(PDO $pdo, string $table, string $column): bool
{
    $s = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $s->execute([$table, $column]);
    return (bool)$s->fetchColumn();
}

function add_column(PDO $pdo, string $table, string $column, string $definition): void
{
    if (!column_exists($pdo, $table, $column)) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

/** Banco vazio (ex.: PC da recepção recém-instalado): cria as tabelas base a partir do schema.sql. */
function install_base_schema(PDO $pdo): void
{
    $t = $pdo->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users'")->fetchColumn();
    if ($t) return;
    foreach ([__DIR__ . '/../schema.sql', __DIR__ . '/../sql/schema.sql'] as $file) {
        if (!is_file($file)) continue;
        $sql = preg_replace('~^\s*--.*$~m', '', (string)file_get_contents($file));
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            $pdo->exec($stmt);
        }
        return;
    }
    throw new RuntimeException('Banco vazio e schema.sql não encontrado.');
}

function migrate(PDO $pdo): void
{
    $T = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
    install_base_schema($pdo);
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (
        k VARCHAR(80) PRIMARY KEY, v MEDIUMTEXT NULL, updated_at DATETIME NOT NULL) $T");

    $version = (int)($pdo->query("SELECT v FROM settings WHERE k = 'schema_version'")->fetchColumn() ?: 0);
    if ($version >= SCHEMA_VERSION) return;

    if ($version < 1) {
        // Usuários: gestor (admin), funcionário (staff) e aluno (student).
        $pdo->exec("ALTER TABLE users MODIFY role VARCHAR(20) NOT NULL");
        add_column($pdo, 'users', 'employee_id', 'CHAR(36) NULL');
        add_column($pdo, 'users', 'last_login_at', 'DATETIME NULL');

        $pdo->exec("CREATE TABLE IF NOT EXISTS employees (
            id CHAR(36) PRIMARY KEY,
            name VARCHAR(160) NOT NULL,
            position VARCHAR(30) NOT NULL DEFAULT 'recepcao',
            job_title VARCHAR(80) NULL,
            cpf VARCHAR(14) NULL,
            email VARCHAR(190) NULL,
            phone VARCHAR(30) NULL,
            birth_date DATE NULL,
            hired_at DATE NULL,
            salary_cents INT UNSIGNED NULL,
            address VARCHAR(255) NULL,
            notes TEXT NULL,
            permissions VARCHAR(255) NOT NULL DEFAULT '',
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL) $T");

        $pdo->exec("CREATE TABLE IF NOT EXISTS employee_shifts (
            id CHAR(36) PRIMARY KEY,
            employee_id CHAR(36) NOT NULL,
            weekday TINYINT NOT NULL,
            start_time TIME NOT NULL,
            end_time TIME NOT NULL,
            label VARCHAR(80) NULL,
            INDEX idx_shift_emp (employee_id),
            CONSTRAINT fk_shift_emp FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE CASCADE) $T");

        add_column($pdo, 'students', 'birth_date', 'DATE NULL');
        add_column($pdo, 'students', 'address', 'VARCHAR(255) NULL');
        add_column($pdo, 'students', 'emergency_contact', 'VARCHAR(160) NULL');
        add_column($pdo, 'students', 'notes', 'TEXT NULL');

        add_column($pdo, 'plans', 'description', 'VARCHAR(255) NULL');
        add_column($pdo, 'plans', 'features', 'TEXT NULL');
        add_column($pdo, 'plans', 'featured', 'TINYINT(1) NOT NULL DEFAULT 0');
        add_column($pdo, 'plans', 'sort_order', 'INT NOT NULL DEFAULT 0');

        add_column($pdo, 'payments', 'provider', 'VARCHAR(30) NULL');
        add_column($pdo, 'payments', 'provider_ref', 'VARCHAR(120) NULL');
        add_column($pdo, 'payments', 'received_by', 'CHAR(36) NULL');

        add_column($pdo, 'access_events', 'registered_by', 'CHAR(36) NULL');

        $pdo->exec("CREATE TABLE IF NOT EXISTS access_devices (
            id CHAR(36) PRIMARY KEY,
            name VARCHAR(80) NOT NULL,
            token_hash CHAR(64) NOT NULL UNIQUE,
            active TINYINT(1) NOT NULL DEFAULT 1,
            last_seen_at DATETIME NULL,
            created_at DATETIME NOT NULL) $T");

        $pdo->exec("CREATE TABLE IF NOT EXISTS videos (
            id CHAR(36) PRIMARY KEY,
            title VARCHAR(160) NOT NULL,
            equipment VARCHAR(120) NULL,
            category VARCHAR(60) NULL,
            youtube_id VARCHAR(20) NOT NULL,
            description TEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL) $T");

        $pdo->exec("CREATE TABLE IF NOT EXISTS plan_requests (
            id CHAR(36) PRIMARY KEY,
            student_id CHAR(36) NOT NULL,
            plan_id CHAR(36) NOT NULL,
            kind VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pendente',
            note VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            resolved_at DATETIME NULL,
            resolved_by CHAR(36) NULL,
            INDEX idx_req_status (status),
            CONSTRAINT fk_req_student FOREIGN KEY (student_id) REFERENCES students(id),
            CONSTRAINT fk_req_plan FOREIGN KEY (plan_id) REFERENCES plans(id)) $T");
    }

    if ($version < 2) {
        // Minha conta: nome de exibição, usuário para login, foto e encerramento de sessões.
        add_column($pdo, 'users', 'name', 'VARCHAR(160) NULL');
        add_column($pdo, 'users', 'username', 'VARCHAR(40) NULL');
        add_column($pdo, 'users', 'avatar_at', 'DATETIME NULL');
        add_column($pdo, 'users', 'session_ver', 'INT NOT NULL DEFAULT 0');
        add_column($pdo, 'users', 'password_changed_at', 'DATETIME NULL');
        $idx = $pdo->query("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND INDEX_NAME = 'uq_users_username'")->fetchColumn();
        if (!$idx) $pdo->exec('ALTER TABLE users ADD UNIQUE KEY uq_users_username (username)');

        $pdo->exec("CREATE TABLE IF NOT EXISTS user_avatars (
            user_id CHAR(36) PRIMARY KEY,
            mime VARCHAR(30) NOT NULL,
            data MEDIUMBLOB NOT NULL,
            updated_at DATETIME NOT NULL) $T");

        // Estatísticas do site: sem IP guardado, só um código diário anônimo por visitante.
        $pdo->exec("CREATE TABLE IF NOT EXISTS site_visits (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME NOT NULL,
            day DATE NOT NULL,
            visitor CHAR(16) NOT NULL,
            path VARCHAR(190) NOT NULL,
            source VARCHAR(40) NOT NULL,
            referrer_host VARCHAR(120) NULL,
            device VARCHAR(10) NOT NULL,
            browser VARCHAR(20) NOT NULL,
            INDEX idx_visits_day (day),
            INDEX idx_visits_created (created_at)) $T");

        $pdo->exec("CREATE TABLE IF NOT EXISTS site_events (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            created_at DATETIME NOT NULL,
            day DATE NOT NULL,
            visitor CHAR(16) NOT NULL,
            event VARCHAR(40) NOT NULL,
            label VARCHAR(120) NULL,
            INDEX idx_events_day (day)) $T");
    }

    if ($version < 3) {
        // Sincronização nuvem <-> PC da recepção: cada linha guarda quando mudou (UTC, milissegundos).
        $pdo->exec("CREATE TABLE IF NOT EXISTS sync_tombstones (
            tbl VARCHAR(40) NOT NULL,
            row_id VARCHAR(80) NOT NULL,
            sync_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
            PRIMARY KEY (tbl, row_id),
            INDEX idx_tomb_sync (sync_at)) $T");

        // Leitor facial: id do usuário dentro do iDFace.
        add_column($pdo, 'students', 'face_id', 'BIGINT NULL');
        add_column($pdo, 'employees', 'face_id', 'BIGINT NULL');
        add_column($pdo, 'access_events', 'employee_id', 'CHAR(36) NULL');
        add_column($pdo, 'access_events', 'direction', 'VARCHAR(10) NULL');
        add_column($pdo, 'access_events', 'event_code', 'INT NULL');
        add_column($pdo, 'access_events', 'person_name', 'VARCHAR(160) NULL');

        // Pedidos para o PC da recepção executar no leitor (cadastrar rosto, liberar catraca...).
        $pdo->exec("CREATE TABLE IF NOT EXISTS device_commands (
            id CHAR(36) PRIMARY KEY,
            kind VARCHAR(30) NOT NULL,
            person_type VARCHAR(10) NULL,
            person_id CHAR(36) NULL,
            status VARCHAR(15) NOT NULL DEFAULT 'pendente',
            payload VARCHAR(255) NULL,
            result VARCHAR(255) NULL,
            created_by CHAR(36) NULL,
            created_at DATETIME NOT NULL,
            done_at DATETIME NULL,
            sync_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
            INDEX idx_cmd_status (status),
            INDEX idx_device_commands_sync (sync_at)) $T");

        require_once __DIR__ . '/sync.php';
        foreach (array_keys(SYNC_TABLES) as $t) {
            if (!column_exists($pdo, $t, 'sync_at')) {
                $pdo->exec("ALTER TABLE `$t` ADD COLUMN sync_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3), ADD INDEX idx_{$t}_sync (sync_at)");
            }
        }
    }

    $pdo->prepare("REPLACE INTO settings (k, v, updated_at) VALUES ('schema_version', ?, ?)")
        ->execute([(string)SCHEMA_VERSION, date('Y-m-d H:i:s')]);
}
