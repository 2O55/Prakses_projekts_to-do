<?php
session_start();
include 'db.php';
include 'audit.php';
include 'email_helper.php';
$message = "";
$showLoginButton = false;

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = filter_input(INPUT_POST, "username", FILTER_SANITIZE_SPECIAL_CHARS);
    $email = filter_input(INPUT_POST, "email", FILTER_SANITIZE_EMAIL);
    $password = filter_input(INPUT_POST, "password", FILTER_SANITIZE_SPECIAL_CHARS);

    if (empty($username)) {
        $message = "Lūdzu ievadi lietotājvārdu!";
    } elseif (empty($email)) {
        $message = "Lūdzu ievadi e-pastu!";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Nepareizs e-pasta formāts!";
    } elseif (empty($password)) {
        $message = "Lūdzu ievadi paroli!";
    } else {
        $checkUsername = $conn->prepare("SELECT * FROM users WHERE username = ?");
        $checkUsername->bind_param("s", $username);
        $checkUsername->execute();
        $resultUsername = $checkUsername->get_result();

        $checkEmail = $conn->prepare("SELECT * FROM users WHERE email = ?");
        $checkEmail->bind_param("s", $email);
        $checkEmail->execute();
        $resultEmail = $checkEmail->get_result();

        if ($resultUsername->num_rows > 0) {
            $message = "Šāds lietotājvārds jau eksistē!";
        } elseif ($resultEmail->num_rows > 0) {
            $message = "Šāds e-pasts jau eksistē!";
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            
            $verificationToken = bin2hex(random_bytes(32));
            
            $sql = "INSERT INTO users (username, email, password, role_id, email_verified, verification_token) VALUES (?, ?, ?, 1, 0, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssss", $username, $email, $hash, $verificationToken);

            if ($stmt->execute()) {
                $newUserId = $stmt->insert_id;
                
                sendVerificationEmail($email, $username, $verificationToken);
                
                $message = "Reģistrācija veiksmīga! Lūdzu, pārbaudi savu e-pastu un noklikšķini uz verifikācijas saites, lai aktivizētu kontu.";
                $showLoginButton = false;
                
                addToLog($conn, $newUserId, $username, "user", "REGISTER", "Jauns konts reģistrēts ar e-pastu: " . $email . " (nav verificēts)");
            } else {
                $message = "Kļūda: " . $conn->error;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="lv">

<head>
    <meta charset="UTF-8">
    <title>Reģistrācija</title>
   <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">


</head>

<body>
    <div class="auth-container">
        <h2>Reģistrācija</h2>

        <form method="POST" action="" class="auth-form">
            <input type="text" name="username" placeholder="Lietotājvārds" required>
            <input type="email" name="email" placeholder="E-pasts" required>
            <input type="password" name="password" placeholder="Parole" required>
            <button type="submit">Reģistrēties</button>
        </form>

        <div class="auth-secondary">
            <p class="message"><?php echo $message; ?></p>

            <?php if ($showLoginButton): ?>
                <a href="login.php" class="login-btn">Pieslēgties</a>
            <?php endif; ?>

            <p>Jau ir konts? <a href="login.php">Pieslēgties</a></p>
        </div>
    </div>
</body>

</html>