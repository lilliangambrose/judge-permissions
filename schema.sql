CREATE TABLE users (
    id INTEGER PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1))
);

CREATE TABLE contests (
    id INTEGER PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    scoring_open INTEGER NOT NULL DEFAULT 0 CHECK (scoring_open IN (0, 1)),
    results_published INTEGER NOT NULL DEFAULT 0 CHECK (results_published IN (0, 1))
);

CREATE TABLE contest_members (
    contest_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    role VARCHAR(20) NOT NULL CHECK (role IN ('admin', 'judge', 'viewer')),
    PRIMARY KEY (contest_id, user_id),
    FOREIGN KEY (contest_id) REFERENCES contests(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE entries (
    id INTEGER PRIMARY KEY,
    contest_id INTEGER NOT NULL,
    title VARCHAR(150) NOT NULL,
    FOREIGN KEY (contest_id) REFERENCES contests(id)
);

CREATE TABLE judge_assignments (
    entry_id INTEGER NOT NULL,
    judge_id INTEGER NOT NULL,
    PRIMARY KEY (entry_id, judge_id),
    FOREIGN KEY (entry_id) REFERENCES entries(id),
    FOREIGN KEY (judge_id) REFERENCES users(id)
);
