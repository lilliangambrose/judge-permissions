<?php

declare(strict_types=1);

final class PermissionService
{
    private PDO $database;
    private ?int $userId;

    private const ROLES = ['admin', 'judge', 'viewer'];

    public function __construct(PDO $database, ?int $userId)
    {
        $this->database = $database;
        $this->userId = $userId !== null && $userId > 0 ? $userId : null;
    }

    public function canViewContest(int $contestId): bool
    {
        return $this->contestContext($contestId) !== null;
    }

    public function canManageContest(int $contestId): bool
    {
        $context = $this->contestContext($contestId);

        return $context !== null && $context['role'] === 'admin';
    }

    public function canViewResults(int $contestId): bool
    {
        $context = $this->contestContext($contestId);

        if ($context === null) {
            return false;
        }

        return $context['role'] === 'admin'
            || (int) $context['results_published'] === 1;
    }

    public function canViewEntry(int $entryId): bool
    {
        $context = $this->entryContext($entryId);

        if ($context === null) {
            return false;
        }

        if ($context['role'] === 'admin') {
            return true;
        }

        if ($context['role'] === 'judge') {
            return $context['assigned_judge_id'] !== null;
        }

        return (int) $context['results_published'] === 1;
    }

    public function canSubmitScore(int $entryId): bool
    {
        $context = $this->entryContext($entryId);

        if ($context === null) {
            return false;
        }

        return $context['role'] === 'judge'
            && $context['assigned_judge_id'] !== null
            && (int) $context['scoring_open'] === 1
            && (int) $context['results_published'] === 0;
    }

    private function contestContext(int $contestId): ?array
    {
        if ($contestId < 1) {
            return null;
        }

        return $this->fetchContext(
            'SELECT members.role,
                    contests.scoring_open,
                    contests.results_published
             FROM contest_members AS members
             JOIN users ON users.id = members.user_id
             JOIN contests ON contests.id = members.contest_id
             WHERE users.id = :user_id
               AND users.is_active = 1
               AND contests.id = :contest_id',
            ['contest_id' => $contestId]
        );
    }

    private function entryContext(int $entryId): ?array
    {
        if ($entryId < 1) {
            return null;
        }

        return $this->fetchContext(
            'SELECT members.role,
                    contests.scoring_open,
                    contests.results_published,
                    assignments.judge_id AS assigned_judge_id
             FROM entries
             JOIN contests ON contests.id = entries.contest_id
             JOIN contest_members AS members
               ON members.contest_id = contests.id
             JOIN users ON users.id = members.user_id
             LEFT JOIN judge_assignments AS assignments
               ON assignments.entry_id = entries.id
              AND assignments.judge_id = users.id
             WHERE users.id = :user_id
               AND users.is_active = 1
               AND entries.id = :entry_id',
            ['entry_id' => $entryId]
        );
    }

    private function fetchContext(string $sql, array $parameters): ?array
    {
        if ($this->userId === null) {
            return null;
        }

        $statement = $this->database->prepare($sql);

        if ($statement === false) {
            throw new RuntimeException('Unable to check permissions.');
        }

        $parameters['user_id'] = $this->userId;

        if (!$statement->execute($parameters)) {
            throw new RuntimeException('Unable to check permissions.');
        }

        $context = $statement->fetch(PDO::FETCH_ASSOC);

        if ($context === false) {
            if ($statement->errorCode() !== '00000') {
                throw new RuntimeException('Unable to check permissions.');
            }

            return null;
        }

        if (!in_array($context['role'], self::ROLES, true)) {
            return null;
        }

        return $context;
    }
}
