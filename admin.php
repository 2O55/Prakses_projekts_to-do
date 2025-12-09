<?php
session_start();
include 'db.php';
include 'audit.php';

if (!isset($_SESSION['user_id']) || !isset($_SESSION['role_id']) || $_SESSION['role_id'] != 2) {
  header("Location: index.php");
  exit;
}

$message = "";

$whereA = [];
$paramsA = [];
$typesA = '';

if (isset($_GET['audit_user']) && $_GET['audit_user'] !== '') {
  $whereA[] = 'user_id = ?';
  $paramsA[] = (int)$_GET['audit_user'];
  $typesA .= 'i';
}


$auditSql = "SELECT * FROM audit_log";
if (count($whereA) > 0) {
  $auditSql .= " WHERE " . implode(' AND ', $whereA);
}
$auditSql .= " ORDER BY id DESC LIMIT 500";

$auditStmt = $conn->prepare($auditSql);
if (count($paramsA) > 0) {
  $bind_names[] = $typesA;
  for ($i = 0; $i < count($paramsA); $i++) {
    $bind_name = 'abind' . $i;
    $$bind_name = $paramsA[$i];
    $bind_names[] = &$$bind_name;
  }
  call_user_func_array(array($auditStmt, 'bind_param'), $bind_names);
}
$auditStmt->execute();
$auditResult = $auditStmt->get_result();

$historyStmt = $conn->prepare("SELECT * FROM task_history ORDER BY id DESC LIMIT 500");
$historyStmt->execute();
$historyResult = $historyStmt->get_result();

$defaultSection = '';
if (isset($_GET['section']) && ($_GET['section'] === 'audit' || $_GET['section'] === 'history')) {
  $defaultSection = $_GET['section'];
} elseif (isset($_GET['audit_user']) && $_GET['audit_user'] !== '') {

  $defaultSection = 'audit';
} elseif ((isset($_GET['task_id']) && $_GET['task_id'] !== '') || (isset($_GET['user_id']) && $_GET['user_id'] !== '')) {
  $defaultSection = 'history';
}

?>

<!DOCTYPE html>
<html lang="lv">

<head>
  <meta charset="UTF-8">
  <title>Admin panelis</title>
  <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">

</head>

<body>
  <div class="admin-container">
    <header class="admin-header">
      <h2>Admin panelis</h2>
      <div class="admin-header-meta">Sveiks, <strong><?php echo htmlspecialchars($_SESSION['username']); ?></strong></div>
    </header>

    <div class="admin-actions">
      <button class="btn <?php echo ($defaultSection === 'audit') ? 'active' : ''; ?>" id="btn-audit" onclick="showSection('audit', true)">Audit log</button>
      <button class="btn <?php echo ($defaultSection === 'history') ? 'active' : ''; ?>" id="btn-history" onclick="showSection('history', true)">Uzdevumu vēsture</button>
      <a href="index.php" class="btn btn-link">Atpakaļ uz sākumu</a>
    </div>

    <div id="audit" class="panel-section">
      <h3>Audit loģi</h3>

      <form method="GET" action="admin.php" class="filter-form">
        <div class="filter-row">
          <label>Filtrēt pēc user_id:</label>
          <input type="number" name="audit_user" value="<?php echo isset($_GET['audit_user']) ? (int)$_GET['audit_user'] : ''; ?>">
          <input type="hidden" name="section" value="audit">
          <div class="filter-actions">
            <button type="submit" class="btn">Filtrēt</button>
            <a href="admin.php?section=audit" class="btn btn-link">Notīrīt</a>
          </div>
        </div>
      </form>

      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>User ID</th>
              <th>Username</th>
              <th>Role</th>
              <th>Action type</th>
              <th>Action</th>
              <th>Laiks</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($row = $auditResult->fetch_assoc()): ?>
              <tr>
                <td><?php echo htmlspecialchars($row['id'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($row['user_id'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($row['username'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($row['role_name'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($row['action_type'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($row['action'] ?? ''); ?></td>
                <td><?php
                    $created_at = $row['created_at'] ?? '';
                    if (!empty($created_at) && $created_at != '0000-00-00 00:00:00' && strtotime($created_at) > strtotime('2000-01-01')) {
                      echo date('d/m/Y H:i:s', strtotime($created_at));
                    } else {
                      echo '-';
                    }
                    ?></td>
              </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>
    </div>

    <div id="history" class="panel-section" style="display:none;">
      <h3>Uzdevumu vēsture</h3>

      <form method="GET" action="admin.php" class="filter-form">
        <div class="filter-row">
          <label>Filtrēt pēc task_id:</label>
          <input type="number" name="task_id" value="<?php echo isset($_GET['task_id']) ? (int)$_GET['task_id'] : ''; ?>">
          <label>vai user_id:</label>
          <input type="number" name="user_id" value="<?php echo isset($_GET['user_id']) ? (int)$_GET['user_id'] : ''; ?>">
          <input type="hidden" name="section" value="history">
          <div class="filter-actions">
            <button type="submit" class="btn">Filtrēt</button>
            <a href="admin.php?section=history" class="btn btn-link">Notīrīt</a>
          </div>
        </div>
      </form>

      <?php

      $where = [];
      $params = [];
      $types = '';

      if (isset($_GET['task_id']) && $_GET['task_id'] !== '') {
        $where[] = 'task_id = ?';
        $params[] = (int)$_GET['task_id'];
        $types .= 'i';
      }
      if (isset($_GET['user_id']) && $_GET['user_id'] !== '') {
        $where[] = 'user_id = ?';
        $params[] = (int)$_GET['user_id'];
        $types .= 'i';
      }

      $sql = "SELECT * FROM task_history";
      if (count($where) > 0) {
        $sql .= " WHERE " . implode(' AND ', $where);
      }
      $sql .= " ORDER BY id DESC LIMIT 500";

      $stmt = $conn->prepare($sql);
      if (count($params) > 0) {

        $bind_names[] = $types;
        for ($i = 0; $i < count($params); $i++) {
          $bind_name = 'bind' . $i;
          $$bind_name = $params[$i];
          $bind_names[] = &$$bind_name;
        }
        call_user_func_array(array($stmt, 'bind_param'), $bind_names);
      }
      $stmt->execute();
      $res = $stmt->get_result();
      ?>

      <?php
      function getActionTypeLabel($action_type) {
        $labels = [
          'CREATED' => 'Izveidots',
          'UPDATED' => 'Rediģēts',
          'DELETED' => 'Dzēsts',
          'COMPLETED' => 'Pabeigts',
          'REOPENED' => 'Atvērts',
          'SUBTASK_ADDED' => 'Apakšuzdevums pievienots',
          'SUBTASK_COMPLETED' => 'Apakšuzdevums pabeigts',
          'SUBTASK_REOPENED' => 'Apakšuzdevums atvērts',
          'SUBTASK_DELETED' => 'Apakšuzdevums dzēsts',
        ];
        return $labels[$action_type] ?? $action_type;
      }

      function getPriorityLabel($priority) {
        $labels = [
          'red' => 'Augsta',
          'orange' => 'Vidēja',
          'green' => 'Zema',
        ];
        return $labels[$priority] ?? ($priority ?: '-');
      }
      ?>

      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>ID</th>
              <th>Uzdevuma ID</th>
              <th>Lietotāja ID</th>
              <th>Darbība</th>
              <th>Vecais teksts</th>
              <th>Jaunais teksts</th>
              <th>Prioritāte</th>
              <th>Termiņš</th>
              <th>Apraksts</th>
              <th>Laiks</th>
            </tr>
          </thead>
          <tbody>
            <?php while ($r = $res->fetch_assoc()): ?>
              <tr>
                <td><?php echo htmlspecialchars($r['id'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($r['task_id'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($r['user_id'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars(getActionTypeLabel($r['action_type'] ?? '')); ?></td>
                <td><?php echo htmlspecialchars($r['old_text'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars($r['new_text'] ?? ''); ?></td>
                <td><?php echo htmlspecialchars(getPriorityLabel($r['priority'] ?? null)); ?></td>
                <td><?php 
                    $deadline = $r['deadline'] ?? null;
                    if (!empty($deadline) && $deadline !== '0000-00-00' && strtotime($deadline) > strtotime('2000-01-01')) {
                      $deadline_ts = strtotime($deadline);
                      $deadline_time = date('H:i:s', $deadline_ts);
                      if ($deadline_time !== '00:00:00' && $deadline_time !== '23:59:00') {
                        echo date('d/m/Y H:i', $deadline_ts);
                      } else {
                        echo date('d/m/Y', $deadline_ts);
                      }
                    } else {
                      echo '-';
                    }
                    ?></td>
                <td><?php echo htmlspecialchars($r['description'] ?? ''); ?></td>
                <td><?php
                    $created_at = $r['created_at'] ?? '';
                    if (!empty($created_at) && $created_at != '0000-00-00 00:00:00' && strtotime($created_at) > strtotime('2000-01-01')) {
                      echo date('d/m/Y H:i:s', strtotime($created_at));
                    } else {
                      echo '-';
                    }
                    ?></td>
              </tr>
            <?php endwhile; ?>
          </tbody>
        </table>
      </div>

    </div>

  </div>

  <script>
    function showSection(id, setActive) {
      var sections = document.querySelectorAll('.panel-section');
      sections.forEach(function(s) {
        s.style.display = 'none';
      });
      var el = document.getElementById(id);
      if (el) el.style.display = 'block';


      if (setActive) {
        var btnAudit = document.getElementById('btn-audit');
        var btnHistory = document.getElementById('btn-history');
        if (btnAudit) btnAudit.classList.remove('active');
        if (btnHistory) btnHistory.classList.remove('active');
        if (id === 'audit' && btnAudit) btnAudit.classList.add('active');
        if (id === 'history' && btnHistory) btnHistory.classList.add('active');
      }
    }


    document.addEventListener('DOMContentLoaded', function() {
      var serverDefault = '<?php echo $defaultSection; ?>';
      if (serverDefault === '') {
        showSection('audit', false);
      } else {
        showSection(serverDefault, true);
      }
    });
  </script>

</body>

</html>