<?php
/**
 * Hanuman Call Taxi - Temporary Admin Account Provisioner
 * 
 * SECURITY WARNING:
 * Delete this file immediately after creating your administrator account!
 */

require_once dirname(__DIR__) . '/includes/db.php';

$message = '';
$generatedHash = '';
$sampleSql = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = isset($_POST['username']) ? trim((string)$_POST['username']) : '';
    $password = isset($_POST['password']) ? (string)$_POST['password'] : '';

    if ($username === '' || strlen($password) < 8) {
        $message = 'Error: Please provide a username and a password of at least 8 characters.';
    } else {
        $generatedHash = password_hash($password, PASSWORD_DEFAULT);
        $escapedUsername = addslashes($username);
        $escapedHash = addslashes($generatedHash);

        $sampleSql = "INSERT INTO hanuman_call_taxi.admins (username, password_hash)\nVALUES ('{$escapedUsername}', '{$escapedHash}')\nON DUPLICATE KEY UPDATE password_hash = '{$escapedHash}';";

        if (isset($_POST['insert_directly'])) {
            try {
                $db = getDbConnection();
                $stmt = $db->prepare("INSERT INTO admins (username, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = ?");
                $stmt->bind_param('sss', $username, $generatedHash, $generatedHash);
                $stmt->execute();
                $stmt->close();
                $message = "Admin user '{$username}' created/updated successfully! You can now log in at login.php. REMEMBER TO DELETE THIS FILE.";
            } catch (Throwable $e) {
                $message = 'Database error: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Create Admin Account - Hanuman Call Taxi</title>
    <style>
        body { font-family: sans-serif; background: #0f172a; color: #f8fafc; padding: 2rem; max-width: 650px; margin: 0 auto; }
        .card { background: #1e293b; padding: 2rem; border-radius: 8px; border: 1px solid #334155; }
        .alert { padding: 1rem; border-radius: 6px; margin-bottom: 1.5rem; background: #374151; }
        .alert-success { background: rgba(16, 185, 129, 0.2); border: 1px solid #10b981; color: #6ee7b7; }
        .alert-warning { background: rgba(245, 158, 11, 0.2); border: 1px solid #f59e0b; color: #fbbf24; }
        input[type="text"], input[type="password"] { width: 100%; padding: 0.75rem; margin: 0.5rem 0 1rem; background: #0f172a; border: 1px solid #334155; color: #fff; border-radius: 6px; box-sizing: border-box; }
        button { background: #f59e0b; color: #0f172a; font-weight: bold; padding: 0.75rem 1.5rem; border: none; border-radius: 6px; cursor: pointer; }
        pre { background: #0f172a; padding: 1rem; border-radius: 6px; overflow-x: auto; color: #a5f3fc; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Hanuman Call Taxi - Make Admin</h1>
        <div class="alert alert-warning">
            <strong>Security Notice:</strong> Delete <code>admin/make_admin.php</code> immediately after creating your administrator account!
        </div>

        <?php if (!empty($message)): ?>
            <div class="alert alert-success"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST">
            <label>Username:</label>
            <input type="text" name="username" value="admin" required>

            <label>Password (min 8 chars):</label>
            <input type="password" name="password" required placeholder="Choose a strong password">

            <div style="margin-bottom: 1.25rem;">
                <label>
                    <input type="checkbox" name="insert_directly" value="1" checked>
                    Insert directly into database (recommended)
                </label>
            </div>

            <button type="submit">Generate Hash & Create Admin</button>
        </form>

        <?php if (!empty($generatedHash)): ?>
            <h2 style="margin-top: 2rem; font-size: 1.1rem;">Generated Password Hash:</h2>
            <pre><?= htmlspecialchars($generatedHash, ENT_QUOTES, 'UTF-8') ?></pre>

            <h2 style="margin-top: 1.5rem; font-size: 1.1rem;">Equivalent SQL Command:</h2>
            <pre><?= htmlspecialchars($sampleSql, ENT_QUOTES, 'UTF-8') ?></pre>
        <?php endif; ?>

        <p style="margin-top: 2rem;">
            <a href="login.php" style="color: #f59e0b;">Go to Admin Login &rarr;</a>
        </p>
    </div>
</body>
</html>
