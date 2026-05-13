<?php
/**
 * Login Page — login.php
 *
 * Uses Google Identity Services (client-side) to authenticate users.
 * No client secret required — uses the credential (ID token) returned
 * by Google's JavaScript library, verifies it server-side, and creates
 * a session.
 *
 * Flow:
 * 1. Page loads with Google Sign-In button
 * 2. User clicks → Google returns an ID token (JWT) via callback
 * 3. JavaScript POSTs the token to this same page
 * 4. PHP verifies the token, upserts the user, signs a session JWT, sets cookie
 * 5. Returns JSON with redirect URL
 */

session_start();
require_once '.env.php';
require_once 'includes/jwt.php';
require_once 'includes/db.php';

// ─────────────────────────────────────────────────────────────────────────────
// Handle POST: verify Google ID token and create session
// ─────────────────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    $input = json_decode(file_get_contents('php://input'), true);
    $credential = $input['credential'] ?? '';

    if (empty($credential)) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing credential']);
        exit;
    }

    // Decode the Google ID token (JWT) without a library
    // Google ID tokens are JWTs — we verify the payload claims
    $parts = explode('.', $credential);
    if (count($parts) !== 3) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid token format']);
        exit;
    }

    // Decode payload
    $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);

    if (!$payload) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid token payload']);
        exit;
    }

    // Verify essential claims
    $now = time();

    // Check issuer
    if (!in_array($payload['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Invalid token issuer']);
        exit;
    }

    // Check audience matches our client ID
    if (($payload['aud'] ?? '') !== GOOGLE_CLIENT_ID) {
        http_response_code(401);
        echo json_encode(['error' => 'Token audience mismatch']);
        exit;
    }

    // Check expiry
    if (($payload['exp'] ?? 0) < $now) {
        http_response_code(401);
        echo json_encode(['error' => 'Token expired']);
        exit;
    }

    // Extract user info
    $googleId = $payload['sub'] ?? '';
    $email    = $payload['email'] ?? '';
    $name     = $payload['name'] ?? '';
    $avatar   = $payload['picture'] ?? '';

    if (empty($googleId) || empty($email)) {
        http_response_code(400);
        echo json_encode(['error' => 'Missing user information in token']);
        exit;
    }

    // Upsert user in database
    try {
        $pdo = getDb();

        $stmt = $pdo->prepare(
            'INSERT INTO users (google_id, name, email, avatar, last_login)
             VALUES (:google_id, :name, :email, :avatar, NOW())
             ON DUPLICATE KEY UPDATE
                 name       = VALUES(name),
                 email      = VALUES(email),
                 avatar     = VALUES(avatar),
                 last_login = NOW()'
        );
        $stmt->execute([
            ':google_id' => $googleId,
            ':name'      => $name,
            ':email'     => $email,
            ':avatar'    => $avatar,
        ]);

        // Fetch user row
        $fetchStmt = $pdo->prepare(
            'SELECT id, email, role FROM users WHERE google_id = :google_id LIMIT 1'
        );
        $fetchStmt->execute([':google_id' => $googleId]);
        $user = $fetchStmt->fetch();

    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Database error']);
        exit;
    }

    if (!$user) {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to retrieve user']);
        exit;
    }

    // Sign our own JWT for the session
    $jwtPayload = [
        'id'    => (int) $user['id'],
        'email' => $user['email'],
        'role'  => $user['role'],
        'name'  => $name,
        'avatar'=> $avatar,
        'iat'   => $now,
        'exp'   => $now + 604800, // 7 days
    ];

    $token = signJWT($jwtPayload);

    // Set cookie
    $isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
    setcookie('civiclens_token', $token, [
        'expires'  => $now + 604800,
        'path'     => '/',
        'httponly'  => true,
        'samesite' => 'Strict',
        'secure'   => $isHttps,
    ]);

    echo json_encode(['success' => true, 'redirect' => 'dashboard.php']);
    exit;
}

// ─────────────────────────────────────────────────────────────────────────────
// GET: Render the login page with Google Sign-In button
// ─────────────────────────────────────────────────────────────────────────────
$clientId = GOOGLE_CLIENT_ID;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — CivicLens</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">

    <!-- Google Identity Services library -->
    <script src="https://accounts.google.com/gsi/client" async defer></script>

    <style>
        :root {
            --navy: #1F3864;
            --blue: #2E74B5;
            --light-bg: #F8F9FA;
            --white: #FFFFFF;
            --text: #1a1a1a;
            --text-muted: #6b7280;
            --border: #e5e7eb;
        }
        [data-theme="dark"] { --light-bg: #0f1117; --white: #1a1d27; --text: #e5e7eb; --text-muted: #9ca3af; --border: #2d3140; }
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        html { font-size: 16px; }
        body {
            font-family: 'Inter', sans-serif;
            color: var(--text);
            background-color: var(--light-bg);
            line-height: 1.6;
            display: flex;
            flex-direction: column;
            min-height: 100vh;
        }
        .navbar {
            position: sticky; top: 0; z-index: 100;
            background-color: var(--white);
            border-bottom: 1px solid var(--border);
            height: 64px;
            display: flex; align-items: center; padding: 0 2rem;
        }
        .navbar__brand {
            display: flex; align-items: center; gap: 0.5rem;
            text-decoration: none; color: var(--navy);
            font-weight: 700; font-size: 1.125rem;
        }
        [data-theme="dark"] .navbar__brand { color: #fff; }
        .navbar__brand img { height: 28px; width: auto; }
        main {
            flex: 1; display: flex; align-items: center;
            justify-content: center; padding: 4rem 2rem;
        }
        .login-card {
            background: var(--white); border: 1px solid var(--border); border-radius: 12px;
            padding: 3rem 2.5rem; max-width: 420px; width: 100%;
            text-align: center;
        }
        .login-card__logo { width: 56px; height: auto; margin-bottom: 1.5rem; }
        .login-card__title {
            font-size: 1.5rem; font-weight: 700; color: var(--navy); margin-bottom: 0.5rem;
        }
        [data-theme="dark"] .login-card__title { color: #fff; }
        .login-card__subtitle {
            font-size: 0.9375rem; color: var(--text-muted); margin-bottom: 2rem;
        }
        #g_id_onload, .g_id_signin { display: flex; justify-content: center; }
        .login-error {
            display: none; margin-top: 1rem; padding: 0.75rem 1rem;
            background: #FEE2E2; border: 1px solid #EF4444; border-radius: 8px; color: #991B1B;
            font-size: 0.875rem;
        }
        [data-theme="dark"] .login-error { background: #422006; border-color: #92400E; color: #FDE68A; }
        .login-error.is-visible { display: block; }
        .footer {
            background-color: var(--navy); color: #fff;
            padding: 1.5rem 2rem; text-align: center; font-size: 0.875rem; opacity: 0.9;
        }
        [data-theme="dark"] .footer { background: #0a0b0e; }
    </style>
    <link rel="stylesheet" href="assets/css/animations.css">
</head>
<body>
<div class="bg-animated"></div>
<div class="bg-dots"></div>

    <nav class="navbar" role="navigation" aria-label="Main navigation">
        <a href="index.php" class="navbar__brand" aria-label="CivicLens home">
            <img src="assets/img/logo-icon.svg" alt="CivicLens icon" width="28" height="28">
            CivicLens
        </a>
    </nav>

    <main>
        <div class="login-card animate-scale-in">
            <img src="assets/img/logo-icon.svg" alt="CivicLens" class="login-card__logo">
            <h1 class="login-card__title">Sign in to CivicLens</h1>
            <p class="login-card__subtitle">Use your Google account to access budget data</p>

            <!-- Google Sign-In button -->
            <div id="g_id_onload"
                 data-client_id="<?= htmlspecialchars($clientId, ENT_QUOTES, 'UTF-8') ?>"
                 data-callback="handleCredentialResponse"
                 data-auto_prompt="false">
            </div>
            <div class="g_id_signin"
                 data-type="standard"
                 data-size="large"
                 data-theme="outline"
                 data-text="sign_in_with"
                 data-shape="rectangular"
                 data-logo_alignment="left"
                 data-width="300">
            </div>

            <div id="login-error" class="login-error" role="alert"></div>
        </div>
    </main>

    <footer class="footer" role="contentinfo">
        ITP07 | 22-ITE-08 Group 3 | Universidad de Dagupan
    </footer>

    <script>
    // Dark mode
    (function(){var s=localStorage.getItem('civiclens-theme');if(s==='dark'||(!s&&window.matchMedia('(prefers-color-scheme:dark)').matches)){document.documentElement.setAttribute('data-theme','dark');}})();
    function handleCredentialResponse(response) {
        var errorEl = document.getElementById('login-error');
        errorEl.classList.remove('is-visible');

        fetch('login.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ credential: response.credential })
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
            if (data.success) {
                window.location.href = data.redirect;
            } else {
                errorEl.textContent = data.error || 'Sign-in failed. Please try again.';
                errorEl.classList.add('is-visible');
            }
        })
        .catch(function() {
            errorEl.textContent = 'Network error. Please check your connection.';
            errorEl.classList.add('is-visible');
        });
    }
    </script>

</body>
</html>
