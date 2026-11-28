<?php
/**
 * SmartPark seed script. Run from the project folder:   php data/seed.php
 *
 *  - adds 1,000+ parking locations spread across all 50 states + DC (sample addresses)
 *  - adds the named accounts (administrators and regular users) and 20 more regular users
 *  - gives every user without a vehicle one or two vehicles, and (only when there are no reservations yet)
 *    adds about 150 sample reservations so the administrator's vehicle views have data
 *
 * Safe to run more than once: accounts that already exist are left alone, and locations
 * are only added when the table holds fewer than 1,000 rows.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Run this from the command line: php data/seed.php'); }

require __DIR__ . '/../includes/functions.php';   // this file lives in /data, next to the database
$pdo = db();

/* ------------------------------------------------------------------ accounts */
// name, username, email, password, role
$accounts = [
    ['Site Administrator', 'admin',  'admin@smartpark.com',  'Admin1234!', 'admin'],
    ['Demo Driver',        'demo',   'demo@smartpark.com',   'Park1234!',  'user'],
    ['Brad Smith',         'bsmith', 'bsmith@smartpark.com', 'mysecret',   'admin'],
    ['Paul Jones',         'pjones', 'pjones@smartpark.com', 'acrobat',    'user'],
];
$others = ['Emma Johnson', 'Liam Williams', 'Olivia Brown', 'Noah Davis', 'Ava Miller', 'Ethan Wilson', 'Sophia Moore',
           'Mason Taylor', 'Isabella Anderson', 'Lucas Thomas', 'Mia Jackson', 'Logan White', 'Charlotte Harris',
           'James Martin', 'Amelia Thompson', 'Benjamin Garcia', 'Harper Martinez', 'Elijah Robinson', 'Evelyn Clark',
           'Henry Rodriguez'];
foreach ($others as $i => $full) {
    [$first, $last] = explode(' ', $full);
    $username = strtolower($first[0] . $last);
    $accounts[] = [$full, $username, $username . '@example.com', 'Welcome123!', 'user'];
}

$exists = $pdo->prepare('SELECT 1 FROM users WHERE lower(username) = ? OR lower(email) = ?');
$insUser = $pdo->prepare('INSERT INTO users (name, username, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?, ?)');
$addedUsers = 0;
foreach ($accounts as $i => [$name, $username, $email, $password, $role]) {
    $exists->execute([$username, $email]);
    if ($exists->fetchColumn()) { continue; }
    $insUser->execute([$name, $username, $email, sprintf('303-555-%04d', 100 + $i), password_hash($password, PASSWORD_DEFAULT), $role]);
    $addedUsers++;
}

/* ----------------------------------------------------------------- locations */
// city, state, zip, latitude, longitude, tier (1 = big city/high rates, 3 = smaller city/low rates)
$cities = [
 // tier 1
 ['New York','NY','10001',40.71,-74.01,1],['Los Angeles','CA','90012',34.05,-118.24,1],['Chicago','IL','60601',41.88,-87.63,1],
 ['Houston','TX','77002',29.76,-95.37,1],['Phoenix','AZ','85004',33.45,-112.07,1],['Philadelphia','PA','19107',39.95,-75.17,1],
 ['San Antonio','TX','78205',29.42,-98.49,1],['San Diego','CA','92101',32.72,-117.16,1],['Dallas','TX','75201',32.78,-96.80,1],
 ['San Jose','CA','95113',37.34,-121.89,1],['Austin','TX','78701',30.27,-97.74,1],['Seattle','WA','98101',47.61,-122.33,1],
 ['Denver','CO','80202',39.74,-104.99,1],['Boston','MA','02108',42.36,-71.06,1],['Washington','DC','20001',38.91,-77.04,1],
 ['Atlanta','GA','30303',33.75,-84.39,1],['Miami','FL','33131',25.76,-80.19,1],['San Francisco','CA','94102',37.78,-122.42,1],
 ['Minneapolis','MN','55401',44.98,-93.27,1],['Nashville','TN','37203',36.16,-86.78,1],['Portland','OR','97204',45.52,-122.68,1],
 ['Las Vegas','NV','89101',36.17,-115.14,1],['Detroit','MI','48226',42.33,-83.05,1],['Charlotte','NC','28202',35.23,-80.84,1],
 ['New Orleans','LA','70112',29.95,-90.07,1],
 // tier 2
 ['Salt Lake City','UT','84101',40.76,-111.89,2],['Kansas City','MO','64106',39.10,-94.58,2],['St. Louis','MO','63101',38.63,-90.20,2],
 ['Columbus','OH','43215',39.96,-83.00,2],['Indianapolis','IN','46204',39.77,-86.16,2],['Cleveland','OH','44113',41.50,-81.69,2],
 ['Pittsburgh','PA','15222',40.44,-80.00,2],['Cincinnati','OH','45202',39.10,-84.51,2],['Baltimore','MD','21202',39.29,-76.61,2],
 ['Milwaukee','WI','53202',43.04,-87.91,2],['Tampa','FL','33602',27.95,-82.46,2],['Orlando','FL','32801',28.54,-81.38,2],
 ['Jacksonville','FL','32202',30.33,-81.66,2],['Raleigh','NC','27601',35.78,-78.64,2],['Richmond','VA','23219',37.54,-77.44,2],
 ['Louisville','KY','40202',38.25,-85.76,2],['Memphis','TN','38103',35.15,-90.05,2],['Oklahoma City','OK','73102',35.47,-97.52,2],
 ['Albuquerque','NM','87102',35.08,-106.65,2],['Tucson','AZ','85701',32.22,-110.97,2],['Sacramento','CA','95814',38.58,-121.49,2],
 ['Omaha','NE','68102',41.26,-95.94,2],['Honolulu','HI','96813',21.31,-157.86,2],['Anchorage','AK','99501',61.22,-149.90,2],
 ['Birmingham','AL','35203',33.52,-86.80,2],['Buffalo','NY','14202',42.89,-78.88,2],['Providence','RI','02903',41.82,-71.41,2],
 ['Hartford','CT','06103',41.76,-72.67,2],['Charleston','SC','29401',32.78,-79.93,2],['Boise','ID','83702',43.62,-116.20,2],
 ['Des Moines','IA','50309',41.59,-93.62,2],['Little Rock','AR','72201',34.75,-92.29,2],['Jackson','MS','39201',32.30,-90.18,2],
 ['Wichita','KS','67202',37.69,-97.34,2],['Madison','WI','53703',43.07,-89.40,2],['Fort Worth','TX','76102',32.75,-97.33,2],
 // tier 3
 ['Wilmington','DE','19801',39.74,-75.55,3],['Burlington','VT','05401',44.48,-73.21,3],['Portland','ME','04101',43.66,-70.26,3],
 ['Manchester','NH','03101',42.99,-71.46,3],['Charleston','WV','25301',38.35,-81.63,3],['Billings','MT','59101',45.78,-108.50,3],
 ['Cheyenne','WY','82001',41.14,-104.82,3],['Fargo','ND','58102',46.88,-96.79,3],['Sioux Falls','SD','57104',43.55,-96.73,3],
 ['Newark','NJ','07102',40.74,-74.17,3],['Lexington','KY','40507',38.04,-84.50,3],['Savannah','GA','31401',32.08,-81.09,3],
 ['Spokane','WA','99201',47.66,-117.43,3],['Reno','NV','89501',39.53,-119.81,3],['Santa Fe','NM','87501',35.69,-105.94,3],
 ['Colorado Springs','CO','80903',38.83,-104.82,3],['Tulsa','OK','74103',36.15,-95.99,3],['El Paso','TX','79901',31.76,-106.49,3],
 ['Fresno','CA','93721',36.74,-119.79,3],['Mobile','AL','36602',30.69,-88.04,3],['Baton Rouge','LA','70801',30.45,-91.19,3],
 ['Knoxville','TN','37902',35.96,-83.92,3],['Greensboro','NC','27401',36.07,-79.79,3],['Norfolk','VA','23510',36.85,-76.29,3],
 ['Rochester','NY','14614',43.16,-77.61,3],['Albany','NY','12207',42.65,-73.76,3],['Grand Rapids','MI','49503',42.96,-85.67,3],
 ['Toledo','OH','43604',41.65,-83.54,3],['Fort Wayne','IN','46802',41.08,-85.14,3],['Lincoln','NE','68508',40.81,-96.70,3],
 ['Duluth','MN','55802',46.79,-92.10,3],['Green Bay','WI','54301',44.52,-88.02,3],['Springfield','IL','62701',39.80,-89.65,3],
 ['Springfield','MO','65806',37.21,-93.29,3],['Chattanooga','TN','37402',35.05,-85.31,3],['Pensacola','FL','32502',30.42,-87.22,3],
 ['Tallahassee','FL','32301',30.44,-84.28,3],['Montgomery','AL','36104',32.38,-86.30,3],['Columbia','SC','29201',34.00,-81.03,3],
 ['Augusta','GA','30901',33.47,-81.97,3],['Fairbanks','AK','99701',64.84,-147.72,3],['Juneau','AK','99801',58.30,-134.42,3],
 ['Hilo','HI','96720',19.71,-155.09,3],['Lubbock','TX','79401',33.58,-101.86,3],['Amarillo','TX','79101',35.22,-101.83,3],
 ['Salem','OR','97301',44.94,-123.04,3],['Eugene','OR','97401',44.05,-123.09,3],['Tacoma','WA','98402',47.25,-122.44,3],
 ['Bakersfield','CA','93301',35.37,-119.02,3],['Provo','UT','84601',40.23,-111.66,3],['Missoula','MT','59802',46.87,-114.00,3],
 ['Casper','WY','82601',42.87,-106.31,3],['Rapid City','SD','57701',44.08,-103.23,3],['Bismarck','ND','58501',46.81,-100.78,3],
 ['Cedar Rapids','IA','52401',41.98,-91.67,3],['Topeka','KS','66603',39.05,-95.68,3],['Jefferson City','MO','65101',38.58,-92.17,3],
 ['Concord','NH','03301',43.21,-71.54,3],['Montpelier','VT','05602',44.26,-72.58,3],['Augusta','ME','04330',44.31,-69.78,3],
 ['Dover','DE','19901',39.16,-75.52,3],['Annapolis','MD','21401',38.98,-76.49,3],['Trenton','NJ','08608',40.22,-74.76,3],
 ['Harrisburg','PA','17101',40.27,-76.88,3],['New Haven','CT','06510',41.31,-72.92,3],['Worcester','MA','01608',42.26,-71.80,3],
];
$perCity = [1 => 14, 2 => 9, 3 => 5];
$streets = ['Main St','Market St','Broadway','1st Ave','Park Ave','Elm St','Oak St','Washington St','Lincoln Ave','Jefferson St',
            'Church St','Union St','Water St','Center St','State St','Pine St','Maple Ave','Cedar St','Lake St','River Rd',
            'Commerce St','Grand Ave','Capitol Ave','Highland Ave','Franklin St','Madison Ave','Jackson St','Walnut St',
            'Spring St','Mill St','Harbor Dr','Station Rd','College Ave','University Blvd','Fulton St','Liberty St',
            'Court St','Chestnut St','Sycamore St','Prospect Ave'];
$types = ['Garage', 'Surface Lot', 'Parking Deck', 'Plaza Garage', 'Lot'];
$rateRange = [1 => [6, 18], 2 => [3, 9], 3 => [1.5, 6]];

/** Place a point on the percentage map (continental US, with small insets for Alaska and Hawaii). */
function map_pos(string $state, float $lat, float $lon): array {
    if ($state === 'AK') { return [7 + mt_rand(0, 8), 86 + mt_rand(0, 6)]; }
    if ($state === 'HI') { return [19 + mt_rand(0, 6), 90 + mt_rand(0, 5)]; }
    $x = ($lon + 125.0) / (125.0 - 66.5) * 100;
    $y = (49.5 - $lat) / (49.5 - 24.5) * 100;
    return [(int)round(min(97, max(3, $x))), (int)round(min(95, max(4, $y)))];
}

$have = (int)$pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn();
$addedLocations = 0;
if ($have < 1000) {
    mt_srand(6465);                       // fixed seed: same data every run
    $rows = [];
    foreach ($cities as [$city, $state, $zip, $lat, $lon, $tier]) {
        $picked = array_rand(array_flip($streets), $perCity[$tier]);
        shuffle($picked);
        foreach ((array)$picked as $street) {
            [$x, $y] = map_pos($state, $lat, $lon);
            [$lo, $hi] = $rateRange[$tier];
            $rate = round(mt_rand((int)($lo * 4), (int)($hi * 4)) / 4, 2);       // quarter-dollar steps
            $type = $types[mt_rand(0, count($types) - 1)];
            $rows[] = [
                "$city $street $type",
                mt_rand(100, 2999) . " $street, $city, $state $zip",
                $rate, $x, $y,
            ];
        }
    }
    shuffle($rows);                       // mix cities so any page of results spans the country
    $pdo->beginTransaction();
    $ins = $pdo->prepare('INSERT INTO locations (name, address, rate, map_x, map_y) VALUES (?, ?, ?, ?, ?)');
    foreach ($rows as $r) { $ins->execute($r); $addedLocations++; }
    $pdo->commit();
}

/* ------------------------------------------------------------------ vehicles */
$makes = [
    'Toyota' => ['Camry', 'Corolla', 'RAV4', 'Tacoma'], 'Honda' => ['Civic', 'Accord', 'CR-V', 'Pilot'],
    'Ford' => ['F-150', 'Escape', 'Mustang', 'Explorer'], 'Chevrolet' => ['Silverado', 'Malibu', 'Equinox', 'Tahoe'],
    'Subaru' => ['Outback', 'Forester', 'Crosstrek'], 'Nissan' => ['Altima', 'Rogue', 'Sentra'],
    'Hyundai' => ['Elantra', 'Tucson', 'Sonata'], 'Tesla' => ['Model 3', 'Model Y'], 'Jeep' => ['Wrangler', 'Cherokee'],
    'Volkswagen' => ['Jetta', 'Tiguan'], 'BMW' => ['X3', '330i'], 'Kia' => ['Soul', 'Sportage'],
];
$colors = ['Black', 'White', 'Silver', 'Gray', 'Red', 'Blue', 'Green', 'Brown', 'Orange', 'Gold'];
mt_srand(64650);
$plateOf = fn() => chr(mt_rand(65, 90)) . chr(mt_rand(65, 90)) . chr(mt_rand(65, 90)) . ' ' . mt_rand(1000, 9999);
$addedVehicles = 0;
$insVeh = $pdo->prepare('INSERT INTO vehicles (user_id, make, model, color, plate) VALUES (?, ?, ?, ?, ?)');
$hasVeh = $pdo->prepare('SELECT COUNT(*) FROM vehicles WHERE user_id = ?');
foreach ($pdo->query('SELECT id FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $uid) {
    $hasVeh->execute([$uid]);
    if ((int)$hasVeh->fetchColumn() > 0) { continue; }
    foreach (range(1, mt_rand(1, 2)) as $n) {
        $make = array_rand($makes);
        $insVeh->execute([$uid, $make, $makes[$make][array_rand($makes[$make])], $colors[array_rand($colors)], $plateOf()]);
        $addedVehicles++;
    }
}

/* -------------------------------------------------------------- reservations */
$addedReservations = 0;
if ((int)$pdo->query('SELECT COUNT(*) FROM reservations')->fetchColumn() === 0) {
    $vehicles = $pdo->query('SELECT * FROM vehicles ORDER BY id')->fetchAll();
    $locIds = $pdo->query('SELECT id FROM locations ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
    $locRow = $pdo->prepare('SELECT name, address, rate FROM locations WHERE id = ?');
    $insRes = $pdo->prepare('INSERT INTO reservations (code, user_id, location_id, vehicle_id, loc_name, loc_address, veh_make, veh_model,
            veh_color, veh_plate, res_date, res_time, duration, total, method, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "Confirmed")');
    $durations = array_keys(DURATIONS);
    $pdo->beginTransaction();
    // A few lots get several reservations each, so the per-lot vehicle view has something to show.
    $busy = array_slice($locIds, 0, 5);
    foreach (range(1, 150) as $n) {
        $v = $vehicles[array_rand($vehicles)];
        $locId = $n <= 60 ? $busy[array_rand($busy)] : $locIds[array_rand($locIds)];
        $locRow->execute([$locId]);
        $l = $locRow->fetch();
        $dur = $durations[array_rand($durations)];
        $insRes->execute(['SP' . strtoupper(substr(md5("seed$n"), 0, 6)), $v['user_id'], $locId, $v['id'], $l['name'], $l['address'],
            $v['make'], $v['model'], $v['color'], $v['plate'], date('Y-m-d', strtotime(mt_rand(-10, 20) . ' days')),
            sprintf('%02d:%02d', mt_rand(6, 20), mt_rand(0, 3) * 15), $dur, round($l['rate'] * (float)$dur, 2),
            mt_rand(0, 1) ? 'Card ending ' . mt_rand(1000, 9999) : 'Apple Pay']);
        $addedReservations++;
    }
    // A few all-day reservations that are in progress when the seed runs, so "Parked now" is not empty.
    // They start 12 hours back, so they cover the present moment in any U.S. time zone.
    foreach (range(1, 10) as $n) {
        $v = $vehicles[array_rand($vehicles)];
        $locId = $busy[($n - 1) % count($busy)];
        $locRow->execute([$locId]);
        $l = $locRow->fetch();
        $when = strtotime('-12 hours');
        $insRes->execute(['SN' . strtoupper(substr(md5("now$n"), 0, 6)), $v['user_id'], $locId, $v['id'], $l['name'], $l['address'],
            $v['make'], $v['model'], $v['color'], $v['plate'], date('Y-m-d', $when), date('H:i', $when), '24',
            round($l['rate'] * 24, 2), 'Apple Pay']);
        $addedReservations++;
    }
    $pdo->commit();
}

$stateCount = count(array_unique(array_column($cities, 1)));
echo "Seed complete.\n";
echo "  Users added:     $addedUsers (total " . $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() . ")\n";
echo "  Vehicles added:  $addedVehicles (total " . $pdo->query('SELECT COUNT(*) FROM vehicles')->fetchColumn() . ")\n";
echo "  Reservations added: $addedReservations (total " . $pdo->query('SELECT COUNT(*) FROM reservations')->fetchColumn() . ")\n";
echo "  Locations added: $addedLocations (total " . $pdo->query('SELECT COUNT(*) FROM locations')->fetchColumn() . ", $stateCount states/DC covered by the seed list)\n";
