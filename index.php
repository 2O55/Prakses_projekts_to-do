<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
  header("Location: login.php");
  exit;
}

$username = $_SESSION['username'];
$role_name = ($_SESSION['role_id'] == 2) ? "admin" : "user";
?>

<!DOCTYPE html>
<html lang="lv">

<head>
  <meta charset="UTF-8">
  <title>To-Do App</title>
  <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">


</head>

<body>
  <div class="index-container">
    <h1>To-Do Projekts strādā!</h1>

    <p class="index-lead">
      Sveiks, <strong><?php echo htmlspecialchars($username); ?></strong>! Tu esi pieslēdzies kā
      <strong><?php echo $role_name; ?></strong>.
    </p>

    <p class="index-lead">Šī ir sākuma lapa.</p>

    <div class="menu-actions">
      <a href="tasks.php" class="login-btn">Mani uzdevumi</a>
      <?php if (isset($_SESSION['role_id']) && $_SESSION['role_id'] == 2): ?>
        <a href="admin.php?section=audit" class="login-btn">Admin panelis</a>
      <?php endif; ?>
      <a href="logout.php" class="logout-link">Izrakstīties</a>
    </div>
  </div>
</body>

</html>