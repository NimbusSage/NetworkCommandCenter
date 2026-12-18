<?php
require_once __DIR__ . '/../includes/auth.php';

test('migration v12 adds role column defaulting to admin', function () {
    $db = fresh_db();
    $db->exec("INSERT INTO users (username, password_hash) VALUES ('legacy', 'x')");
    assert_eq('admin', get_user_role($db, (int)$db->lastInsertRowID()),
        'existing-style insert (no role) must default to admin');
});

test('get_user_role returns stored role', function () {
    $db = fresh_db();
    $db->exec("INSERT INTO users (username, password_hash, role) VALUES ('t', 'x', 'tech')");
    assert_eq('tech', get_user_role($db, (int)$db->lastInsertRowID()));
});

test('get_user_role returns empty string for missing user', function () {
    $db = fresh_db();
    assert_eq('', get_user_role($db, 9999));
});

test('count_users_by_role counts correctly', function () {
    $db = fresh_db();
    $db->exec("INSERT INTO users (username, password_hash, role) VALUES ('a', 'x', 'admin')");
    $db->exec("INSERT INTO users (username, password_hash, role) VALUES ('b', 'x', 'admin')");
    $db->exec("INSERT INTO users (username, password_hash, role) VALUES ('c', 'x', 'tech')");
    assert_eq(2, count_users_by_role($db, 'admin'));
    assert_eq(1, count_users_by_role($db, 'tech'));
});

test('upgrade path: existing pre-v12 user becomes admin after migration', function () {
    require_once __DIR__ . '/../includes/db.php';
    $db = new SQLite3(':memory:');
    // Simulate a real deployed v11 database: users table with no role column,
    // schema_version pinned at 11, one existing operator account.
    $db->exec("CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT UNIQUE NOT NULL, password_hash TEXT NOT NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP)");
    $db->exec("INSERT INTO users (username, password_hash) VALUES ('oldadmin', 'x')");
    $db->exec("CREATE TABLE schema_version (version INTEGER NOT NULL DEFAULT 0)");
    $db->exec("INSERT INTO schema_version (version) VALUES (11)");
    run_migrations($db);
    assert_eq('admin', get_user_role($db, 1), 'existing user must retain full access (admin) after the v12 upgrade');
});

test('role_satisfies: admin satisfies everything, tech only tech', function () {
    assert_true(role_satisfies('admin', 'admin'));
    assert_true(role_satisfies('admin', 'tech'));
    assert_true(role_satisfies('tech', 'tech'));
    assert_true(!role_satisfies('tech', 'admin'));
});
