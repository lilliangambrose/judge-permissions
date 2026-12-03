# Judge Permissions

A small PHP project that checks who can view contest entries, submit scores, and manage a contest.

demo uses fictional accounts and entries.

## Access rules

| Role | Access |
|---|---|
| Admin | Manage contests they belong to and view their entries and results. |
| Judge | View assigned entries and published results. Score assigned entries while scoring is open and results are unpublished. |
| Viewer | View contests they belong to, plus entries and results after publication. |

Inactive accounts and users without contest membership are denied access. Being an admin in one contest does not grant access to another.

## Run the demo

You need PHP 8.3 or newer with PDO and PDO_SQLite enabled. No Composer packages are needed.

From the project folder, run:

```bash
php demo.php
```

The demo creates a temporary SQLite database and prints permission checks for each sample user.

Each action returns true or false. The output shows access before and after results are published.

## Run the tests

```bash
php tests.php
```

A successful run ends with:

```text
298 permission checks passed.
```

The tests cover contest membership, judge assignments, inactive accounts, publication status, and permission changes.

## Files

- permissions.php — permission checks.
- schema.sql — database tables and constraints.
- demo.php — sample users and actions.
- tests.php — checks for the access rules.

## Using it in an application

The application would authenticate the user first, then pass their server-side user ID and database connection to PermissionService.

It would call the relevant permission check before allowing a protected action.
