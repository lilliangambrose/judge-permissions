<?php

declare(strict_types=1);

require __DIR__ . '/permissions.php';

$database = new PDO('sqlite::memory:');
$database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$database->exec('PRAGMA foreign_keys = ON');
$database->exec(file_get_contents(__DIR__ . '/schema.sql'));

$database->exec("INSERT INTO users VALUES
    (1, 'Alex Admin', 1),
    (2, 'Jordan Judge', 1),
    (3, 'Morgan Viewer', 1),
    (4, 'Inactive Admin', 0),
    (5, 'Outside User', 1)");

$database->exec(
    "INSERT INTO contests VALUES (1, 'Sample Contest', 1, 0)"
);

$database->exec("INSERT INTO contest_members VALUES
    (1, 1, 'admin'),
    (1, 2, 'judge'),
    (1, 3, 'viewer'),
    (1, 4, 'admin')");

$database->exec("INSERT INTO entries VALUES
    (101, 1, 'Morning Light'),
    (102, 1, 'Blue Hour')");

$database->exec(
    'INSERT INTO judge_assignments VALUES (101, 2)'
);

$users = [
    1 => 'Contest admin',
    2 => 'Assigned judge',
    3 => 'Viewer',
    4 => 'Inactive admin',
    5 => 'Outside user',
];

$summarize = function () use ($database, $users): array {
    $results = [];

    foreach ($users as $id => $label) {
        $access = new PermissionService($database, $id);

        $results[$label] = [
            'view_contest' => $access->canViewContest(1),
            'manage_contest' => $access->canManageContest(1),
            'view_entry_101' => $access->canViewEntry(101),
            'score_entry_101' => $access->canSubmitScore(101),
            'score_entry_102' => $access->canSubmitScore(102),
            'view_results' => $access->canViewResults(1),
        ];
    }

    return $results;
};

$report = [
    'before_publication' => $summarize(),
];

$database->exec(
    'UPDATE contests
     SET scoring_open = 0, results_published = 1
     WHERE id = 1'
);

$report['after_publication'] = $summarize();

if (PHP_SAPI !== 'cli') {
    header('Content-Type: application/json; charset=utf-8');
}

echo json_encode(
    $report,
    JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR
), PHP_EOL;
