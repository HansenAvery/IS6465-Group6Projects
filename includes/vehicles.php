<?php
declare(strict_types=1);

/* Vehicle and reservation helpers (loaded by functions.php). */

const VEHICLE_COLORS = ['Black', 'White', 'Silver', 'Gray', 'Red', 'Blue', 'Green', 'Yellow', 'Orange',
                        'Brown', 'Beige', 'Gold', 'Purple', 'Other'];

/** Plates are stored upper-case with single spaces. */
function plate_normalize(string $p): string { return strtoupper(trim((string)preg_replace('/\s+/', ' ', $p))); }

/** One vehicle with its owner's name, or null. */
function vehicle_find(int $id): ?array {
    $st = db()->prepare('SELECT v.*, u.name AS owner_name, u.username AS owner_username
                         FROM vehicles v JOIN users u ON u.id = v.user_id WHERE v.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** "Blue Toyota Camry" */
function vehicle_title(array $v): string {
    return trim(($v['color'] ?? '') . ' ' . ($v['make'] ?? '') . ' ' . ($v['model'] ?? ''));
}

/** All vehicles belonging to one user. */
function vehicles_for_user(int $userId): array {
    $st = db()->prepare('SELECT * FROM vehicles WHERE user_id = ? ORDER BY make COLLATE NOCASE, model COLLATE NOCASE, plate');
    $st->execute([$userId]);
    return $st->fetchAll();
}

/** Owners manage their own vehicles; administrators manage everyone's. */
function can_manage_vehicle(array $v): bool {
    $me = current_user();
    return $me !== null && (is_admin() || (int)$v['user_id'] === (int)$me['id']);
}

/** First date still treated as "today or later" (one day of slack covers time-zone differences). */
function recent_cutoff(): string { return date('Y-m-d', strtotime('-1 day')); }

/** Reservations for this vehicle that have not finished yet. */
function vehicle_upcoming_count(int $vehicleId): int {
    $st = db()->prepare('SELECT COUNT(*) FROM reservations WHERE vehicle_id = ? AND res_date >= ?');
    $st->execute([$vehicleId, recent_cutoff()]);
    return (int)$st->fetchColumn();
}

/**
 * Validate the vehicle form. Returns [cleaned values, errors by field].
 * $ignoreId is the vehicle being edited (so its own plate does not count as a duplicate).
 */
function vehicle_validate(array $in, int $ownerId, int $ignoreId = 0): array {
    $v = [
        'make'  => trim((string)($in['make'] ?? '')),
        'model' => trim((string)($in['model'] ?? '')),
        'color' => trim((string)($in['color'] ?? '')),
        'plate' => plate_normalize((string)($in['plate'] ?? '')),
    ];
    $err = [];
    $text = '/^[\p{L}\p{N} .\'&\/-]+$/u';
    if ($v['make'] === '' || mb_strlen($v['make']) > 40 || !preg_match($text, $v['make'])) { $err['make'] = 'Enter the make (for example, Toyota).'; }
    if ($v['model'] === '' || mb_strlen($v['model']) > 40 || !preg_match($text, $v['model'])) { $err['model'] = 'Enter the model (for example, Camry).'; }
    if (!in_array($v['color'], VEHICLE_COLORS, true)) { $err['color'] = 'Choose a color.'; }
    if (!preg_match('/^[A-Z0-9][A-Z0-9 -]{1,9}$/', $v['plate'])) { $err['plate'] = 'Use 2–10 letters, numbers, spaces or dashes.'; }
    else {
        $st = db()->prepare('SELECT 1 FROM vehicles WHERE user_id = ? AND plate = ? COLLATE NOCASE AND id <> ?');
        $st->execute([$ownerId, $v['plate'], $ignoreId]);
        if ($st->fetch()) { $err['plate'] = 'This owner already has a vehicle with that license plate.'; }
    }
    return [$v, $err];
}

/** Reservation rows with live vehicle/location details, falling back to the saved copy once those are deleted. */
const RESERVATION_SELECT = 'SELECT r.*,
        COALESCE(l.name, r.loc_name) AS locName, COALESCE(l.address, r.loc_address) AS address,
        COALESCE(v.make, r.veh_make) AS make, COALESCE(v.model, r.veh_model) AS model,
        COALESCE(v.color, r.veh_color) AS color, COALESCE(v.plate, r.veh_plate) AS plate,
        u.name AS owner_name, u.username AS owner_username
    FROM reservations r
    JOIN users u ON u.id = r.user_id
    LEFT JOIN locations l ON l.id = r.location_id
    LEFT JOIN vehicles v ON v.id = r.vehicle_id';

/** One reservation by its public code (e.g. SP1A2B3C) for one user, or null. */
function reservation_find(string $code, int $userId): ?array {
    $st = db()->prepare(RESERVATION_SELECT . ' WHERE r.code = ? AND r.user_id = ?');
    $st->execute([$code, $userId]);
    return $st->fetch() ?: null;
}

/** A booking can be edited while it is pending or confirmed, has not finished, and its location still exists. */
function reservation_editable(array $r): bool {
    return in_array($r['status'], ['Pending', 'Confirmed'], true) && !empty($r['location_id']) && $r['res_date'] >= recent_cutoff();
}
