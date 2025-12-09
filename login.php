<?php
session_start();

if (!isset($_SESSION['failed_attempts'])) {
    $_SESSION['failed_attempts'] = 0;
}
if (!isset($_SESSION['locked_until'])) {
    $_SESSION['locked_until'] = null;
}

include 'db.php';
include 'audit.php';

if ($_SESSION['locked_until'] !== null && time() >= $_SESSION['locked_until']) {
    $_SESSION['failed_attempts'] = 0;
    $_SESSION['locked_until'] = null;
}

if ($_SESSION['locked_until'] !== null && time() < $_SESSION['locked_until']) {
    $remaining = $_SESSION['locked_until'] - time();
    $minutes = ceil($remaining / 60);
    $message = "Pārāk daudz neveiksmīgu mēģinājumu! Pamēģini vēlreiz pēc $minutes minūtēm.";
} elseif ($_SERVER["REQUEST_METHOD"] == "POST") {
    $login = $_POST['username'];
    $password = $_POST['password'];

    $isEmail = filter_var($login, FILTER_VALIDATE_EMAIL);
    
    if ($isEmail) {
        $sql = "SELECT * FROM users WHERE email = ?";
    } else {
        $sql = "SELECT * FROM users WHERE username = ?";
    }
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $login);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if (password_verify($password, $user['password'])) {
            if (isset($user['email_verified']) && $user['email_verified'] == 0 && $user['role_id'] != 2) {
                $message = "Lūdzu, verificē savu e-pastu pirms pieslēgšanās! Pārbaudi savu e-pasta iesūtni.";
            } else {
                $_SESSION['failed_attempts'] = 0;
                $_SESSION['locked_until'] = null;

                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['username'];
                $_SESSION['role_id'] = $user['role_id'];

                $role_name = ($user['role_id'] == 2) ? "admin" : "user";
                $actionText = ($user['role_id'] == 2) ? "Administrators pieslēdzies" : "Lietotājs pieslēdzies";
                addToLog($conn, $user['id'], $user['username'], $role_name, "LOGIN", $actionText);

                if ($user['role_id'] == 2) {
                    header("Location: index.php");
                } else {
                    header("Location: tasks.php");
                }

                exit;
            }
        } else {
            $_SESSION['failed_attempts']++;

            if ($_SESSION['failed_attempts'] >= 3) {
                $_SESSION['locked_until'] = time() + (1 * 60);
                $message = "Konts bloķēts uz 1 minūti.";


                addToLog($conn, $user['id'], $login, "user", "LOGIN_FAIL_LOCK", "Konts bloķēts uz 1 minūti");
            } else {
                $left = 3 - $_SESSION['failed_attempts'];
                $message = "Nepareiza parole! Atlikuši $left mēģinājumi.";
            }
        }
    } else {
        $message = "Lietotājvārds/e-pasts vai parole nepareiza!";
    }
}
?>

<!DOCTYPE html>
<html lang="lv">

<head>
    <meta charset="UTF-8">
    <title>Pieslēgšanās</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">

</head>

<body>
    <div class="auth-container">
        <h2>Pieslēgšanās</h2>
        <form method="POST" action="" class="auth-form">
            <input type="text" name="username" placeholder="Lietotājvārds vai e-pasts" required>
            <input type="password" name="password" placeholder="Parole" required>
            <button type="submit">Pieslēgties</button>
        </form>
        <div class="auth-secondary">
            <p class="message"><?php echo $message ?? ''; ?></p>
            <p>Nav konta? <a href="register.php">Reģistrēties</a></p>
        </div>
    </div>
</body>

</html>
