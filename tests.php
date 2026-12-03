<?php

declare(strict_types=1);

require __DIR__ . '/permissions.php';

$checks = 0;

function expect(bool $expected, bool $actual, string $label): void
{
    global $checks;
    $checks++;

    if ($expected !== $actual) {
        throw new RuntimeException($label);
    }
}

function database(): PDO
{
    $db = new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec(file_get_contents(__DIR__ . '/schema.sql'));

    $db->exec("INSERT INTO users VALUES
        (1, 'Alex Admin', 1),
        (2, 'Jordan Judge', 1),
        (3, 'Morgan Viewer', 1),
        (4, 'Inactive User', 0),
        (5, 'Outside User', 1),
        (6, 'Other Admin', 1),
        (7, 'Other Judge', 1),
        (8, 'Unassigned Judge', 1)");

    $db->exec("INSERT INTO contests VALUES
        (1, 'Spring Contest', 1, 0),
        (2, 'Other Contest', 1, 0)");

    $db->exec("INSERT INTO contest_members VALUES
        (1, 1, 'admin'),
        (1, 2, 'judge'),
        (1, 3, 'viewer'),
        (1, 4, 'admin'),
        (2, 6, 'admin'),
        (2, 7, 'judge'),
        (1, 8, 'judge')");

    $db->exec("INSERT INTO entries VALUES
        (101, 1, 'Morning Light'),
        (102, 1, 'Blue Hour'),
        (201, 2, 'Quiet Road')");

    $db->exec('INSERT INTO judge_assignments VALUES
        (101, 2),
        (101, 5),
        (101, 7),
        (201, 7)');

    return $db;
}

$tests = [
    'Admins can manage their own contest' => function (): void {
        $db = database();
        $admin = new PermissionService($db, 1);

        expect(true, $admin->canManageContest(1), 'Own contest');
        expect(true, $admin->canViewEntry(101), 'Own entry');
        expect(true, $admin->canViewResults(1), 'Private results');

        expect(false, $admin->canManageContest(2), 'Other contest');
        expect(false, $admin->canViewEntry(201), 'Other entry');
        expect(false, $admin->canSubmitScore(101), 'Admin scoring');
    },

    'Judges need membership and an assignment' => function (): void {
        $db = database();
        $judge = new PermissionService($db, 2);

        expect(true, $judge->canViewContest(1), 'Contest membership');
        expect(true, $judge->canViewEntry(101), 'Assigned entry');
        expect(true, $judge->canSubmitScore(101), 'Assigned scoring');

        expect(false, $judge->canViewEntry(102), 'Unassigned view');
        expect(false, $judge->canSubmitScore(102), 'Unassigned scoring');
        expect(false, $judge->canManageContest(1), 'Judge management');

        $outsider = new PermissionService($db, 5);
        expect(false, $outsider->canSubmitScore(101), 'No membership');

        $otherJudge = new PermissionService($db, 7);
        expect(false, $otherJudge->canViewEntry(101), 'Other contest');

        $unassigned = new PermissionService($db, 8);
        expect(false, $unassigned->canSubmitScore(101), 'No assignment');
    },

    'Publishing results changes access' => function (): void {
        $db = database();
        $viewer = new PermissionService($db, 3);
        $judge = new PermissionService($db, 2);

        expect(false, $viewer->canViewResults(1), 'Private results');
        expect(false, $viewer->canViewEntry(101), 'Private entry');
        expect(false, $judge->canViewResults(1), 'Judge results');

        $db->exec(
            'UPDATE contests SET results_published = 1 WHERE id = 1'
        );

        expect(true, $viewer->canViewResults(1), 'Published results');
        expect(true, $viewer->canViewEntry(101), 'Published entry');
        expect(false, $viewer->canSubmitScore(101), 'Viewer scoring');
        expect(false, $judge->canSubmitScore(101), 'Scoring after publication');

        $outsider = new PermissionService($db, 5);
        expect(false, $outsider->canViewResults(1), 'Outside access');
    },

    'Unknown users and invalid IDs are denied' => function (): void {
        $db = database();

        foreach ([null, 0, -1, 999] as $id) {
            $access = new PermissionService($db, $id);

            expect(false, $access->canViewContest(1), 'Unknown user view');
            expect(false, $access->canManageContest(1), 'Unknown user manage');
            expect(false, $access->canViewEntry(101), 'Unknown user entry');
            expect(false, $access->canSubmitScore(101), 'Unknown user score');
            expect(false, $access->canViewResults(1), 'Unknown user results');
        }

        $admin = new PermissionService($db, 1);

        foreach ([0, -1, 999] as $id) {
            expect(false, $admin->canManageContest($id), 'Invalid contest');
            expect(false, $admin->canViewEntry($id), 'Invalid entry');
        }
    },

    'Permission changes take effect immediately' => function (): void {
        $db = database();
        $judge = new PermissionService($db, 2);

        expect(true, $judge->canSubmitScore(101), 'Initial access');

        $db->exec('UPDATE users SET is_active = 0 WHERE id = 2');

        expect(false, $judge->canSubmitScore(101), 'Disabled account');

        $inactive = new PermissionService($db, 4);
        expect(false, $inactive->canManageContest(1), 'Inactive admin');

        $db->exec('UPDATE users SET is_active = 1 WHERE id = 2');

        $db->exec(
            'DELETE FROM judge_assignments
             WHERE entry_id = 101 AND judge_id = 2'
        );

        expect(false, $judge->canSubmitScore(101), 'Assignment removed');
        expect(true, $judge->canViewContest(1), 'Membership remains');

        $db->exec(
            'DELETE FROM contest_members
             WHERE contest_id = 1 AND user_id = 2'
        );

        expect(false, $judge->canViewContest(1), 'Membership removed');
    },

    'Unknown roles and database errors cannot grant access' => function (): void {
        $db = database();
        $db->exec('PRAGMA ignore_check_constraints = ON');

        $db->exec(
            "UPDATE contest_members
             SET role = 'unexpected'
             WHERE contest_id = 1 AND user_id = 1"
        );

        $access = new PermissionService($db, 1);

        expect(false, $access->canViewContest(1), 'Unknown role view');
        expect(false, $access->canManageContest(1), 'Unknown role manage');

        $broken = new PDO('sqlite::memory:');
        $broken->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
        $thrown = false;

        try {
            $access = new PermissionService($broken, 1);
            $access->canManageContest(1);
        } catch (RuntimeException $error) {
            $thrown = true;
        }

        expect(true, $thrown, 'Failed database lookup');
    },

    'Role and contest-state combinations follow the rules' => function (): void {
        $db = database();
        $access = new PermissionService($db, 2);

        foreach (['admin', 'judge', 'viewer'] as $role) {
            foreach ([0, 1] as $active) {
                foreach ([0, 1] as $assigned) {
                    foreach ([0, 1] as $open) {
                        foreach ([0, 1] as $published) {
                            $statement = $db->prepare(
                                'UPDATE contest_members
                                 SET role = ?
                                 WHERE contest_id = 1 AND user_id = 2'
                            );
                            $statement->execute([$role]);

                            $db->exec(
                                "UPDATE users
                                 SET is_active = $active
                                 WHERE id = 2"
                            );

                            $db->exec(
                                "UPDATE contests
                                 SET scoring_open = $open,
                                     results_published = $published
                                 WHERE id = 1"
                            );

                            $db->exec(
                                'DELETE FROM judge_assignments
                                 WHERE entry_id = 101 AND judge_id = 2'
                            );

                            if ($assigned) {
                                $db->exec(
                                    'INSERT INTO judge_assignments
                                     VALUES (101, 2)'
                                );
                            }

                            expect(
                                (bool) $active,
                                $access->canViewContest(1),
                                'Contest access'
                            );

                            expect(
                                $active === 1 && $role === 'admin',
                                $access->canManageContest(1),
                                'Contest management'
                            );

                            expect(
                                $active === 1
                                    && ($role === 'admin' || $published === 1),
                                $access->canViewResults(1),
                                'Results access'
                            );

                            $view = $role === 'admin'
                                || ($role === 'judge' && $assigned === 1)
                                || ($role === 'viewer' && $published === 1);

                            expect(
                                $active === 1 && $view,
                                $access->canViewEntry(101),
                                'Entry access'
                            );

                            $score = $active === 1
                                && $role === 'judge'
                                && $assigned === 1
                                && $open === 1
                                && $published === 0;

                            expect(
                                $score,
                                $access->canSubmitScore(101),
                                'Scoring access'
                            );
                        }
                    }
                }
            }
        }
    },
];

foreach ($tests as $name => $test) {
    $test();
    echo "PASS: $name\n";
}

echo "$checks permission checks passed.\n";
