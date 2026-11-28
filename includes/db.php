<?php
declare(strict_types=1);

/** Shared PDO connection (SQLite file in /data). Creates tables and seed rows on first run. */
function db(): PDO {
    static $pdo = null;
    if ($pdo) { return $pdo; }
    $dir = __DIR__ . '/../data';
    if (!is_dir($dir)) { mkdir($dir, 0775, true); }
    $pdo = new PDO('sqlite:' . $dir . '/smartpark.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('CREATE TABLE IF NOT EXISTS users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        username TEXT NOT NULL DEFAULT "",
        email TEXT NOT NULL UNIQUE,
        phone TEXT NOT NULL DEFAULT "",
        password_hash TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT "user",
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');
    $pdo->exec('CREATE TABLE IF NOT EXISTS locations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        address TEXT NOT NULL,
        rate REAL NOT NULL,
        map_x INTEGER NOT NULL DEFAULT 50,
        map_y INTEGER NOT NULL DEFAULT 50
    )');

    // Migration: usernames (older databases only have email addresses).
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('username', $cols, true)) {
        $pdo->exec('ALTER TABLE users ADD COLUMN username TEXT NOT NULL DEFAULT ""');
    }
    $taken = array_map('strtolower', $pdo->query('SELECT username FROM users WHERE username <> ""')->fetchAll(PDO::FETCH_COLUMN));
    foreach ($pdo->query('SELECT id, email FROM users WHERE username = ""')->fetchAll() as $u) {
        $base = preg_replace('/[^a-z0-9._-]/', '', strtolower(strstr($u['email'], '@', true) ?: $u['email'])) ?: 'user';
        $name = in_array($base, $taken, true) ? $base . $u['id'] : $base;
        $taken[] = $name;
        $pdo->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$name, $u['id']]);
    }
    $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS users_username_uq ON users (username COLLATE NOCASE)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS locations_name_idx ON locations (name)');

    // Migration for databases created before roles existed: add the column and make every
    // existing account (including Demo Driver) a regular user.
    $cols = array_column($pdo->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    if (!in_array('role', $cols, true)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT 'user'");
        $pdo->exec("UPDATE users SET role = 'user'");
    }

    if ((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) {
        $pdo->prepare('INSERT INTO users (name, username, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute(['Demo Driver', 'demo', 'demo@smartpark.com', '303-555-0100', password_hash('Park1234!', PASSWORD_DEFAULT), 'user']);
    }
    // There must always be at least one administrator; create the default one if none exists.
    if ((int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() === 0) {
        $pdo->prepare('INSERT OR IGNORE INTO users (name, username, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute(['Site Administrator', 'admin', 'admin@smartpark.com', '303-555-0199', password_hash('Admin1234!', PASSWORD_DEFAULT), 'admin']);
        $pdo->exec("UPDATE users SET role = 'admin' WHERE email = 'admin@smartpark.com'");
    }
    if ((int)$pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn() === 0) {
        $ins = $pdo->prepare('INSERT INTO locations (name, address, rate, map_x, map_y) VALUES (?, ?, ?, ?, ?)');
        foreach ([
            ['Parking Location A', '123 Main St, Denver, CO 80202', 3.00, 24, 62],
            ['Parking Location B', '456 Market St, Denver, CO 80203', 5.00, 61, 44],
            ['Parking Location C', '789 Colfax Ave, Denver, CO 80204', 2.00, 83, 82],
        ] as $row) { $ins->execute($row); }
    }
    return $pdo;
}

/** Shape one locations row the way the pages use it. */
function location_row(array $r): array {
    return ['id' => (int)$r['id'], 'name' => $r['name'], 'address' => $r['address'], 'rate' => (float)$r['rate'],
            'x' => (int)$r['map_x'], 'y' => (int)$r['map_y']];
}

/** One location by id, or null. */
function location_find(int|string $id): ?array {
    $st = db()->prepare('SELECT * FROM locations WHERE id = ?');
    $st->execute([(int)$id]);
    $r = $st->fetch();
    return $r ? location_row($r) : null;
}

/** LIKE pattern for a free-text search (name, address, city, state or zip). */
function location_like(string $q): string {
    return '%' . strtr($q, ['\\' => '\\\\', '%' => '\\%', '_' => '\\_']) . '%';
}

function location_count(string $q = ''): int {
    if ($q === '') { return (int)db()->query('SELECT COUNT(*) FROM locations')->fetchColumn(); }
    $st = db()->prepare("SELECT COUNT(*) FROM locations WHERE name LIKE ? ESCAPE '\\' OR address LIKE ? ESCAPE '\\'");
    $like = location_like($q);
    $st->execute([$like, $like]);
    return (int)$st->fetchColumn();
}

/** One page of locations (optionally filtered), keyed by id. */
function location_search(string $q, int $limit, int $offset): array {
    $like = location_like($q);
    $st = db()->prepare("SELECT * FROM locations WHERE (? = '' OR name LIKE ? ESCAPE '\\' OR address LIKE ? ESCAPE '\\') ORDER BY id LIMIT ? OFFSET ?");
    $st->execute([$q, $like, $like, $limit, $offset]);
    $out = [];
    foreach ($st->fetchAll() as $r) { $out[(int)$r['id']] = location_row($r); }
    return $out;
}

/** Every location grouped by state (for the booking drop-down): ['CO' => [rows...], ...]. */
function location_options_by_state(): array {
    $out = [];
    foreach (db()->query('SELECT id, name, address, rate FROM locations ORDER BY name') as $r) {
        $state = preg_match('/,\s*([A-Z]{2})\s+\d{5}/', $r['address'], $m) ? $m[1] : 'Other';
        $out[$state][] = ['id' => (int)$r['id'], 'name' => $r['name'], 'rate' => (float)$r['rate']];
    }
    ksort($out);
    return $out;
}
