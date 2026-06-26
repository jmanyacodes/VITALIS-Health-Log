<?php
// ── api.php — Vitalis REST API ────────────────────────────────────────────────
//
//  MEDICATIONS
//    GET    ?r=medications              list all active medications
//    POST   ?r=medications              create  {name, dosage, frequency, color, notes}
//    PUT    ?r=medications&id=N         update  {name?, dosage?, frequency?, color?, notes?, active?}
//    DELETE ?r=medications&id=N         soft-delete (sets active=0)
//
//  DOSE LOGS
//    GET    ?r=doses[&date=YYYY-MM-DD]  logs for a date (default: today)
//    GET    ?r=doses&medication_id=N    all logs for one med (last 30 days)
//    POST   ?r=doses                    log a dose  {medication_id, taken_at?, note?}
//    DELETE ?r=doses&id=N               remove a dose log
//
//  HEALTH NOTES
//    GET    ?r=notes[&days=N]           last N days of notes (default 7)
//    POST   ?r=notes                    upsert today's note {mood,energy,pain,note,entry_date?}
//
//  DASHBOARD
//    GET    ?r=dashboard                today's summary
// ─────────────────────────────────────────────────────────────────────────────

require_once 'db.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET,POST,PUT,DELETE,OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

$method = $_SERVER['REQUEST_METHOD'];
$r      = trim($_GET['r'] ?? '');
$id     = isset($_GET['id']) ? (int)$_GET['id'] : null;
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

function ok($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode(['ok' => true, 'data' => $data]);
    exit;
}
function err(string $msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}
function clamp(int $v, int $min, int $max): int {
    return max($min, min($max, $v));
}

try {
    $db = db();

    // ══════════════════════════════════════════════════════
    //  MEDICATIONS
    // ══════════════════════════════════════════════════════
    if ($r === 'medications') {

        if ($method === 'GET') {
            $rows = $db->query("SELECT * FROM medications WHERE active=1 ORDER BY name")->fetchAll();
            ok($rows);
        }

        if ($method === 'POST') {
            $name      = trim($body['name']      ?? '');
            $dosage    = trim($body['dosage']     ?? '');
            $frequency = trim($body['frequency']  ?? '');
            $color     = $body['color']  ?? 'cyan';
            $notes     = trim($body['notes']      ?? '');

            if (!$name || !$dosage || !$frequency) err('name, dosage, and frequency are required');

            $valid_colors = ['cyan','green','amber','rose','violet'];
            if (!in_array($color, $valid_colors)) $color = 'cyan';

            $stmt = $db->prepare("INSERT INTO medications (name,dosage,frequency,color,notes) VALUES (?,?,?,?,?)");
            $stmt->execute([$name, $dosage, $frequency, $color, $notes ?: null]);
            $new = $db->query("SELECT * FROM medications WHERE id=".$db->lastInsertId())->fetch();
            ok($new, 201);
        }

        if ($method === 'PUT') {
            if (!$id) err('Missing id');
            $allowed = ['name','dosage','frequency','color','notes','active'];
            $fields  = []; $params = [':id' => $id];
            foreach ($allowed as $f) {
                if (array_key_exists($f, $body)) {
                    $fields[]    = "$f = :$f";
                    $params[":$f"] = $body[$f];
                }
            }
            if (!$fields) err('Nothing to update');
            $db->prepare("UPDATE medications SET ".implode(',',$fields)." WHERE id=:id")->execute($params);
            ok($db->query("SELECT * FROM medications WHERE id=$id")->fetch());
        }

        if ($method === 'DELETE') {
            if (!$id) err('Missing id');
            $db->prepare("UPDATE medications SET active=0 WHERE id=?")->execute([$id]);
            ok(['deactivated' => $id]);
        }
    }

    // ══════════════════════════════════════════════════════
    //  DOSE LOGS
    // ══════════════════════════════════════════════════════
    if ($r === 'doses') {

        if ($method === 'GET') {
            if (isset($_GET['medication_id'])) {
                $mid  = (int)$_GET['medication_id'];
                $rows = $db->prepare("
                    SELECT dl.*, m.name AS med_name, m.color
                    FROM dose_logs dl
                    JOIN medications m ON m.id = dl.medication_id
                    WHERE dl.medication_id = ?
                      AND dl.taken_at >= NOW() - INTERVAL 30 DAY
                    ORDER BY dl.taken_at DESC
                ");
                $rows->execute([$mid]);
                ok($rows->fetchAll());
            } else {
                $date = $_GET['date'] ?? date('Y-m-d');
                $rows = $db->prepare("
                    SELECT dl.*, m.name AS med_name, m.dosage, m.color
                    FROM dose_logs dl
                    JOIN medications m ON m.id = dl.medication_id
                    WHERE DATE(dl.taken_at) = ?
                    ORDER BY dl.taken_at DESC
                ");
                $rows->execute([$date]);
                ok($rows->fetchAll());
            }
        }

        if ($method === 'POST') {
            $mid      = (int)($body['medication_id'] ?? 0);
            $taken_at = $body['taken_at'] ?? date('Y-m-d H:i:s');
            $note     = trim($body['note'] ?? '');
            if (!$mid) err('medication_id required');

            // verify med exists
            $med = $db->prepare("SELECT id FROM medications WHERE id=? AND active=1");
            $med->execute([$mid]);
            if (!$med->fetch()) err('Medication not found', 404);

            $stmt = $db->prepare("INSERT INTO dose_logs (medication_id, taken_at, note) VALUES (?,?,?)");
            $stmt->execute([$mid, $taken_at, $note ?: null]);
            $new  = $db->query("
                SELECT dl.*, m.name AS med_name, m.dosage, m.color
                FROM dose_logs dl JOIN medications m ON m.id=dl.medication_id
                WHERE dl.id=".$db->lastInsertId()
            )->fetch();
            ok($new, 201);
        }

        if ($method === 'DELETE') {
            if (!$id) err('Missing id');
            $db->prepare("DELETE FROM dose_logs WHERE id=?")->execute([$id]);
            ok(['deleted' => $id]);
        }
    }

    // ══════════════════════════════════════════════════════
    //  HEALTH NOTES
    // ══════════════════════════════════════════════════════
    if ($r === 'notes') {

        if ($method === 'GET') {
            $days = max(1, min(90, (int)($_GET['days'] ?? 7)));
            $rows = $db->prepare("
                SELECT * FROM health_notes
                WHERE entry_date >= CURRENT_DATE - INTERVAL ? DAY
                ORDER BY entry_date DESC
            ");
            $rows->execute([$days]);
            ok($rows->fetchAll());
        }

        if ($method === 'POST') {
            $date   = $body['entry_date'] ?? date('Y-m-d');
            $mood   = clamp((int)($body['mood']   ?? 3), 1, 5);
            $energy = clamp((int)($body['energy'] ?? 3), 1, 5);
            $pain   = clamp((int)($body['pain']   ?? 0), 0, 5);
            $note   = trim($body['note'] ?? '');

            $db->prepare("
                INSERT INTO health_notes (entry_date, mood, energy, pain, note)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE mood=VALUES(mood), energy=VALUES(energy),
                                        pain=VALUES(pain), note=VALUES(note)
            ")->execute([$date, $mood, $energy, $pain, $note ?: null]);

            $saved = $db->query("SELECT * FROM health_notes WHERE entry_date='$date'")->fetch();
            ok($saved);
        }
    }

    // ══════════════════════════════════════════════════════
    //  DASHBOARD
    // ══════════════════════════════════════════════════════
    if ($r === 'dashboard' && $method === 'GET') {
        $today = date('Y-m-d');

        // active med count
        $totalMeds = (int)$db->query("SELECT COUNT(*) FROM medications WHERE active=1")->fetchColumn();

        // unique meds logged today
        $loggedToday = (int)$db->query("
            SELECT COUNT(DISTINCT medication_id) FROM dose_logs WHERE DATE(taken_at)='$today'
        ")->fetchColumn();

        // today's doses with med info
        $todayDoses = $db->prepare("
            SELECT dl.*, m.name AS med_name, m.dosage, m.color
            FROM dose_logs dl JOIN medications m ON m.id=dl.medication_id
            WHERE DATE(dl.taken_at)=?
            ORDER BY dl.taken_at DESC
        ");
        $todayDoses->execute([$today]);

        // today's health note
        $note = $db->query("SELECT * FROM health_notes WHERE entry_date='$today'")->fetch();

        // streak: consecutive days with at least one dose
        $streak = 0;
        $check  = new DateTime();
        $check->modify('-1 day'); // start from yesterday (today not complete yet)
        for ($i = 0; $i < 365; $i++) {
            $d   = $check->format('Y-m-d');
            $cnt = (int)$db->query("SELECT COUNT(*) FROM dose_logs WHERE DATE(taken_at)='$d'")->fetchColumn();
            if ($cnt > 0) { $streak++; $check->modify('-1 day'); }
            else break;
        }

        ok([
            'total_meds'    => $totalMeds,
            'logged_today'  => $loggedToday,
            'today_doses'   => $todayDoses->fetchAll(),
            'health_note'   => $note ?: null,
            'streak_days'   => $streak,
            'pulse_pct'     => $totalMeds > 0 ? round(($loggedToday / $totalMeds) * 100) : 0,
        ]);
    }

    err('Unknown resource or method', 404);

} catch (PDOException $e) {
    err('Internal Server Error', 500);
}
