<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
  header("Location: login.php");
  exit;
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$stats = null;
$warning_message = '';
$similar_reports = [];
$saved_reports = [];

function getPeriodLabel($period) {
    $labels = [
        'today' => 'Šodien',
        'week' => '7 dienas',
        'month' => '30 dienas',
        'all' => 'Visu laiku'
    ];
    return $labels[$period] ?? $period;
}

$saved_reports_stmt = $conn->prepare("
    SELECT id, username, period, total_tasks, completed_tasks, active_tasks, incomplete_tasks, created_at
    FROM saved_reports
    WHERE user_id = ?
    ORDER BY created_at DESC
    LIMIT 20
");
$saved_reports_stmt->bind_param("i", $user_id);
$saved_reports_stmt->execute();
$saved_reports_result = $saved_reports_stmt->get_result();
while ($row = $saved_reports_result->fetch_assoc()) {
    $saved_reports[] = $row;
}
$saved_reports_stmt->close();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $period = $_POST['period'] ?? 'week';
    $confirm_create = isset($_POST['confirm_create']) && $_POST['confirm_create'] == '1';
    
    $check_stmt = $conn->prepare("
        SELECT COUNT(*) as count, MAX(created_at) as last_created
        FROM saved_reports
        WHERE user_id = ? AND period = ? 
        AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
    ");
    $check_stmt->bind_param("is", $user_id, $period);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result()->fetch_assoc();
    $check_stmt->close();
    
    if ($check_result['count'] > 0 && !$confirm_create) {
        $warning_message = "Līdzīga atskaite jau eksistē (izveidota: " . 
            date('d.m.Y H:i', strtotime($check_result['last_created'])) . "). " .
            "Vai tiešām vēlaties izveidot jaunu atskaiti?";
        
        $similar_stmt = $conn->prepare("
            SELECT id, username, period, total_tasks, completed_tasks, active_tasks, incomplete_tasks, created_at
            FROM saved_reports
            WHERE user_id = ? AND period = ? 
            AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ORDER BY created_at DESC
        ");
        $similar_stmt->bind_param("is", $user_id, $period);
        $similar_stmt->execute();
        $similar_result = $similar_stmt->get_result();
        while ($row = $similar_result->fetch_assoc()) {
            $similar_reports[] = $row;
        }
        $similar_stmt->close();
    } else {
        if ($confirm_create) {
            $delete_stmt = $conn->prepare("
                DELETE FROM saved_reports
                WHERE user_id = ? AND period = ? 
                AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
            ");
            $delete_stmt->bind_param("is", $user_id, $period);
            $delete_stmt->execute();
            $delete_stmt->close();
        }
        
        $save_report = 1;
        $stmt = $conn->prepare("CALL GenerateTaskReport(?, ?, ?)");
        $stmt->bind_param("isi", $user_id, $period, $save_report);
        $stmt->execute();
        $stats = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        
        $saved_reports_stmt = $conn->prepare("
            SELECT id, username, period, total_tasks, completed_tasks, active_tasks, incomplete_tasks, created_at
            FROM saved_reports
            WHERE user_id = ?
            ORDER BY created_at DESC
            LIMIT 20
        ");
        $saved_reports_stmt->bind_param("i", $user_id);
        $saved_reports_stmt->execute();
        $saved_reports_result = $saved_reports_stmt->get_result();
        $saved_reports = [];
        while ($row = $saved_reports_result->fetch_assoc()) {
            $saved_reports[] = $row;
        }
        $saved_reports_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="lv">
<head>
  <meta charset="UTF-8">
  <title>Atskaite</title>
  <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
  <style>
    body .container {
      max-width: 600px;
    }
  </style>
</head>
<body>
  <div class="container">
    <h2>Uzdevumu atskaite</h2>
    
    <form method="POST" class="auth-form">
      <div>
        <label for="period">Periods:</label>
        <select name="period" id="period">
          <option value="today" <?php echo (isset($_POST['period']) && $_POST['period'] == 'today') ? 'selected' : ''; ?>>Šodien</option>
          <option value="week" <?php echo (!isset($_POST['period']) || $_POST['period'] == 'week') ? 'selected' : ''; ?>>7 dienas</option>
          <option value="month" <?php echo (isset($_POST['period']) && $_POST['period'] == 'month') ? 'selected' : ''; ?>>30 dienas</option>
          <option value="all" <?php echo (isset($_POST['period']) && $_POST['period'] == 'all') ? 'selected' : ''; ?>>Visu laiku</option>
        </select>
      </div>
      
      <?php if ($warning_message && !$confirm_create): ?>
        <div class="message">
          <p><strong>Brīdinājums:</strong> <?php echo htmlspecialchars($warning_message); ?></p>
          
          <?php if (!empty($similar_reports)): ?>
            <p><strong>Esošās atskaites:</strong></p>
            <?php foreach ($similar_reports as $similar): ?>
              <p>
                Izveidota: <?php echo date('d.m.Y H:i', strtotime($similar['created_at'])); ?><br>
                Rezultāti: Kopā: <?php echo $similar['total_tasks']; ?>, 
                Pabeigti: <?php echo $similar['completed_tasks']; ?>, 
                Aktīvi: <?php echo $similar['active_tasks']; ?>, 
                Nepabeigtie: <?php echo $similar['incomplete_tasks']; ?>
              </p>
            <?php endforeach; ?>
          <?php endif; ?>
          
          <div>
            <input type="hidden" name="period" value="<?php echo htmlspecialchars($period); ?>">
            <input type="hidden" name="confirm_create" value="1">
            <button type="submit">Jā, izveidot jaunu</button>
            <a href="report.php" class="login-btn" style="display: block; text-align: center; margin-top: 10px;">Atcelt</a>
          </div>
        </div>
      <?php else: ?>
        <button type="submit">Sagatavot atskaiti</button>
      <?php endif; ?>
    </form>
    
    <?php if ($stats): ?>
      <div style="margin-top: 24px; padding: 16px; background: rgba(255, 255, 255, 0.95); border-radius: 12px; border: 1px solid #e5e7eb;">
        <h3>Atskaite izveidota</h3>
        <p>
          <strong>Izveidoja:</strong> <?php echo htmlspecialchars($username); ?><br>
          <strong>Izveidots:</strong> <?php echo date('d.m.Y H:i'); ?><br>
          <strong>Periods:</strong> <?php echo getPeriodLabel($period); ?>
        </p>
        <h4>Rezultāti:</h4>
        <p>Kopā: <?php echo $stats['total_tasks']; ?></p>
        <p>Pabeigti: <?php echo $stats['completed_tasks']; ?></p>
        <p>Aktīvi: <?php echo $stats['active_tasks']; ?></p>
        <p>Nepabeigtie: <?php echo $stats['incomplete_tasks']; ?></p>
      </div>
    <?php endif; ?>
    
    <?php if (!empty($saved_reports)): ?>
      <div style="margin-top: 32px;">
        <h3>Saglabātās atskaites</h3>
        <div class="table-responsive">
          <table class="data-table">
            <thead>
              <tr>
                <th>Periods</th>
                <th>Izveidoja</th>
                <th>Izveidots</th>
                <th>Kopā</th>
                <th>Pabeigti</th>
                <th>Aktīvi</th>
                <th>Nepabeigtie</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($saved_reports as $report): ?>
                <tr>
                  <td><?php echo getPeriodLabel($report['period']); ?></td>
                  <td><?php echo htmlspecialchars($report['username']); ?></td>
                  <td><?php echo date('d.m.Y H:i', strtotime($report['created_at'])); ?></td>
                  <td><?php echo $report['total_tasks']; ?></td>
                  <td><?php echo $report['completed_tasks']; ?></td>
                  <td><?php echo $report['active_tasks']; ?></td>
                  <td><?php echo $report['incomplete_tasks']; ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
    
    <p style="margin-top: 24px;">
      <a href="tasks.php" class="back-link">Atpakaļ uz uzdevumiem</a>
    </p>
  </div>
</body>
</html>
