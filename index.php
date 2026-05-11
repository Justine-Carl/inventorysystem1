<?php
session_start();
require_once 'db_connect.php';

// CSRF Token Generation
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$remembered_user = isset($_COOKIE['remember_user']) ? $_COOKIE['remember_user'] : '';

// Hardcoded Users (Note: In production, these should also be hashed)
$static_users = [
    'superadmin' => [
        'password' => 'super123', 
        'role' => 'Super Admin', 
        'db_id' => 1 
    ],
    'admin' => [
        'password' => 'admin123', 
        'role' => 'Admin',
        'db_id' => 2 
    ],
    'staff'=> [
        'password' => 'staff123', 
        'role' => 'Regular',
        'db_id' => 3 
    ]
];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // CSRF Validation
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        die("CSRF token validation failed.");
    }

    $username = htmlspecialchars(trim($_POST['username']), ENT_QUOTES, 'UTF-8');
    $password = $_POST['password'];
    $remember = isset($_POST['remember']);

    if (array_key_exists($username, $static_users) && $password === $static_users[$username]['password']) {
        session_regenerate_id(true);
        $_SESSION['username'] = $username;
        $_SESSION['role'] = $static_users[$username]['role'];
        $_SESSION['user_id'] = $static_users[$username]['db_id']; 
        
        if ($remember) {
            setcookie('remember_user', $username, time() + (86400 * 30), "/", "", true, true);
        } else {
            setcookie('remember_user', '', time() - 3600, "/");
        }

        header("Location: dashboard.php");
        exit();
    } else {
        try {
            $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND status = 'Active'");
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            // SQL Injection prevented via prepared statements
            // Hashed Password Check
            if ($user && password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['username'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['user_id'] = $user['id'];

                if ($remember) {
                    setcookie('remember_user', $username, time() + (86400 * 30), "/", "", true, true);
                }

                header("Location: dashboard.php");
                exit();
            } else {
                $error = "Invalid username or password!";
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <title>Inventory System - Login</title>
</head>
<body class="login-page">
    <div class="login-container">
        <div class="login-header">
            <div class="login-icon">
                <i class="fas fa-boxes-stacked"></i>
            </div>
            <h2>Inventory System</h2>
            <p>Sign in to access your dashboard</p>
        </div>

        <?php if(isset($error)): ?>
            <div class="error-msg">
                <i class="fas fa-circle-exclamation"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
            
            <div class="input-group">
                <label><i class="fas fa-user"></i> Username</label>
                <input type="text" name="username" placeholder="Enter your username" value="<?php echo htmlspecialchars($remembered_user); ?>" required autofocus>
            </div>
            
            <div class="input-group">
                <label><i class="fas fa-lock"></i> Password</label>
                <input type="password" name="password" placeholder="Enter your password" required>
            </div>

            <div class="remember-me-container" style="display: flex; align-items: center; margin-bottom: 20px; color: white; font-size: 0.9rem;">
                <input type="checkbox" name="remember" id="remember" <?php echo $remembered_user ? 'checked' : ''; ?> style="margin-right: 10px; cursor: pointer;">
                <label for="remember" style="cursor: pointer;">Remember Me</label>
            </div>

            <button type="submit" class="login-btn">
                <span>Sign In</span>
                <i class="fas fa-arrow-right"></i>
            </button>
        </form>

        <div class="login-footer">
            <h1>Final Requirements</h1>
            <br>
            <h3>Inventory System</h3>
        </div>
    </div>
</body>
</html>