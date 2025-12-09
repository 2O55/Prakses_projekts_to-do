<?php
session_start();
include 'db.php';
include 'audit.php';

$message = "";
$success = false;

if (isset($_GET['token']) && !empty($_GET['token'])) {
    $token = filter_input(INPUT_GET, 'token', FILTER_SANITIZE_STRING);
    
    $sql = "SELECT id, username, email, email_verified FROM users WHERE verification_token = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        
        if ($user['email_verified'] == 1) {
            $message = "Jūsu e-pasts jau ir verificēts!";
            $success = true;
        } else {
            $updateSql = "UPDATE users SET email_verified = 1, verification_token = NULL WHERE id = ?";
            $updateStmt = $conn->prepare($updateSql);
            $updateStmt->bind_param("i", $user['id']);
            
            if ($updateStmt->execute()) {
                $message = "E-pasts veiksmīgi verificēts! Tagad varat pieslēgties.";
                $success = true;
                
                addToLog($conn, $user['id'], $user['username'], "user", "EMAIL_VERIFIED", "E-pasts verificēts: " . $user['email']);
            } else {
                $message = "Kļūda verifikācijas procesā. Lūdzu, mēģiniet vēlreiz.";
            }
        }
    } else {
        $message = "Nederīga vai novecojusi verifikācijas saite. Lūdzu, reģistrējieties vēlreiz vai sazinieties ar atbalstu.";
    }
} else {
    $message = "Verifikācijas saite nav pareiza.";
}
?>

<!DOCTYPE html>
<html lang="lv">

<head>
    <meta charset="UTF-8">
    <title>E-pasta verifikācija</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
</head>

<body>
    <div class="auth-container">
        <h2>E-pasta verifikācija</h2>
        
        <div class="auth-secondary">
            <p class="message" style="<?php echo $success ? 'color: #10b981;' : 'color: #ef4444;'; ?>">
                <?php echo $message; ?>
            </p>
            
            <?php if ($success): ?>
                <a href="login.php" class="login-btn">Pieslēgties</a>
            <?php else: ?>
                <a href="register.php" class="login-btn">Reģistrēties vēlreiz</a>
            <?php endif; ?>
            
            <p><a href="login.php">Atgriezties pie pieslēgšanās</a></p>
        </div>
    </div>
</body>

</html>

