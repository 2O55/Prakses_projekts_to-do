<?php
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
  header("Location: login.php");
  exit;
}

$user_id = $_SESSION['user_id'];

$sql = "SELECT * FROM tasks WHERE user_id = ?";
$sql .= " AND completed_at IS NULL AND (deadline IS NULL OR deadline >= NOW())";

$sql .= " ORDER BY 
        CASE priority WHEN 'red' THEN 1 WHEN 'orange' THEN 2 WHEN 'green' THEN 3 END ASC,
        CASE WHEN deadline IS NULL THEN 1 ELSE 0 END ASC,
        deadline ASC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$tasksResult = $stmt->get_result();
$tasks = [];
while ($row = $tasksResult->fetch_assoc()) {
  $tasks[] = $row;
}
$stmt->close();

$tasksByDate = [];
$todayKey = date('Y-m-d');

foreach ($tasks as $task) {
  $dateKey = '';
  
  if (!empty($task['deadline'])) {
    $deadlineTimestamp = strtotime($task['deadline']);
    if ($deadlineTimestamp !== false) {
      $dateKey = date('Y-m-d', $deadlineTimestamp);
    }
  }
  
  if (empty($dateKey)) {
    $dateKey = $todayKey;
  }
  
  if (!empty($dateKey)) {
    if (!isset($tasksByDate[$dateKey])) {
      $tasksByDate[$dateKey] = [];
    }
    $tasksByDate[$dateKey][] = $task;
  }
}

$currentMonth = isset($_GET['month']) ? (int)$_GET['month'] : date('n');
$currentYear = isset($_GET['year']) ? (int)$_GET['year'] : date('Y');

$monthNames = ['', 'Janvāris', 'Februāris', 'Marts', 'Aprīlis', 'Maijs', 'Jūnijs', 
               'Jūlijs', 'Augusts', 'Septembris', 'Oktobris', 'Novembris', 'Decembris'];

$daysInMonth = date('t', mktime(0, 0, 0, $currentMonth, 1, $currentYear));

$firstDayOfWeek = date('w', mktime(0, 0, 0, $currentMonth, 1, $currentYear));
$firstDayOfWeek = ($firstDayOfWeek == 0) ? 6 : $firstDayOfWeek - 1;

$nextMonth = $currentMonth + 1;
$nextYear = $currentYear;
if ($nextMonth > 12) {
  $nextMonth = 1;
  $nextYear++;
}

$prevMonth = $currentMonth - 1;
$prevYear = $currentYear;
if ($prevMonth < 1) {
  $prevMonth = 12;
  $prevYear--;
}

$today = date('Y-m-d');

$selectedDay = isset($_GET['day']) ? $_GET['day'] : null;
?>

<!DOCTYPE html>
<html lang="lv">

<head>
  <meta charset="UTF-8">
  <title>Kalendārs - Mani uzdevumi</title>
  <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
</head>

<body>
  <div class="container container-wide">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
      <h2 style="margin: 0;">
        <?php if ($selectedDay): ?>
          Dienas skats - <?php echo date('d.m.Y', strtotime($selectedDay)); ?>
        <?php else: ?>
          Kalendārs - Aktīvie uzdevumi
        <?php endif; ?>
      </h2>
      <div style="display: flex; gap: 10px;">
        <?php if ($selectedDay): ?>
          <a href="calendar.php<?php echo isset($_GET['month']) ? '?month=' . (int)$_GET['month'] . '&year=' . (int)$_GET['year'] : ''; ?>" class="back-link">⬅ Atpakaļ uz kalendāru</a>
        <?php endif; ?>
        <a href="tasks.php" class="back-link">⬅ Atpakaļ uz sarakstu</a>
      </div>
    </div>

    <?php if ($selectedDay): ?>
      <?php
      $dayTasks = isset($tasksByDate[$selectedDay]) ? $tasksByDate[$selectedDay] : [];
      $dayName = date('l', strtotime($selectedDay));
      $dayNamesLv = [
        'Monday' => 'Pirmdiena',
        'Tuesday' => 'Otrdiena',
        'Wednesday' => 'Trešdiena',
        'Thursday' => 'Ceturtdiena',
        'Friday' => 'Piektdiena',
        'Saturday' => 'Sestdiena',
        'Sunday' => 'Svētdiena'
      ];
      $dayNameLv = $dayNamesLv[$dayName] ?? $dayName;
      ?>
      <div style="background: #ffffff; border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.1);">
        <h3 style="margin-top: 0; margin-bottom: 20px;">
          <?php echo $dayNameLv . ', ' . date('d.m.Y', strtotime($selectedDay)); ?>
        </h3>
        
        <?php if (!empty($dayTasks)): ?>
          <ul class="task-list" style="margin: 0; padding: 0;">
            <?php foreach ($dayTasks as $task): ?>
              <li class="task-item priority-<?php echo $task['priority']; ?>" style="margin-bottom: 12px;">
                <div class="task-main">
                  <div class="task-primary">
                    <span class="priority-dot priority-<?php echo $task['priority']; ?>"></span>
                    <span class="task-text">
                      <?php echo htmlspecialchars($task['task_text']); ?>
                    </span>
                    <?php if (!empty($task['deadline'])): ?>
                      <span class="task-deadline">📅 <?php
                        $deadline_dt = new DateTime($task['deadline']);
                        $deadline_time = $deadline_dt->format('H:i:s');
                        if ($deadline_time !== '00:00:00' && $deadline_time !== '23:59:00') {
                          echo $deadline_dt->format("d/m/Y H:i");
                        } else {
                          echo $deadline_dt->format("d/m/Y");
                        }
                      ?></span>
                    <?php else: ?>
                      <span class="task-deadline">📅 Šodien</span>
                    <?php endif; ?>
                  </div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p style="color: #6b7280; text-align: center; padding: 40px 0;">Šajā dienā nav uzdevumu</p>
        <?php endif; ?>
      </div>
    <?php else: ?>
    <div class="simple-calendar">
      <div class="calendar-header">
        <?php
        $prevUrl = '?month=' . $prevMonth . '&year=' . $prevYear;
        $nextUrl = '?month=' . $nextMonth . '&year=' . $nextYear;
        ?>
        <a href="<?php echo $prevUrl; ?>" class="calendar-nav">‹</a>
        <h2><?php echo $monthNames[$currentMonth] . ' ' . $currentYear; ?></h2>
        <a href="<?php echo $nextUrl; ?>" class="calendar-nav">›</a>
      </div>
      
      <table class="calendar-table">
        <thead>
          <tr>
            <th>P</th>
            <th>O</th>
            <th>T</th>
            <th>C</th>
            <th>P</th>
            <th>S</th>
            <th>Sv</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $day = 1;
          
          echo '<tr>';
          for ($i = 0; $i < 7; $i++) {
            if ($i < $firstDayOfWeek) {
              echo '<td class="empty-day"></td>';
            } else {
              $dateKey = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
              $isToday = ($dateKey == $today);
              $dayTasks = isset($tasksByDate[$dateKey]) ? $tasksByDate[$dateKey] : [];
              $dayUrl = '?day=' . $dateKey . '&month=' . $currentMonth . '&year=' . $currentYear;
              
              echo '<td class="' . ($isToday ? 'today' : '') . ' calendar-day-cell" style="cursor: pointer;" onclick="window.location.href=\'' . htmlspecialchars($dayUrl) . '\'">';
              echo '<div class="day-number">' . $day . '</div>';
              
              if (!empty($dayTasks)) {
                echo '<div class="day-tasks">';
                $taskCount = 0;
                foreach ($dayTasks as $task) {
                  if ($taskCount < 3) {
                    $priorityClass = !empty($task['priority']) ? 'priority-' . $task['priority'] : '';
                    $taskText = htmlspecialchars($task['task_text']);
                    if (strlen($taskText) > 15) {
                      $taskText = substr($taskText, 0, 15) . '...';
                    }
                    
                    $timeDisplay = '';
                    if (!empty($task['deadline'])) {
                      $deadline_dt = new DateTime($task['deadline']);
                      $deadline_time = $deadline_dt->format('H:i:s');
                      if ($deadline_time !== '00:00:00' && $deadline_time !== '23:59:00') {
                        $timeDisplay = ' <span style="font-size: 11px; opacity: 0.7;">' . $deadline_dt->format('H:i') . '</span>';
                      }
                    }
                    
                    echo '<div class="calendar-task-item ' . $priorityClass . '">' . $taskText . $timeDisplay . '</div>';
                  }
                  $taskCount++;
                }
                if ($taskCount > 3) {
                  echo '<div class="calendar-task-more">+' . ($taskCount - 3) . ' vairāk</div>';
                }
                echo '</div>';
              }
              
              echo '</td>';
              $day++;
            }
          }
          echo '</tr>';
          
          while ($day <= $daysInMonth) {
            echo '<tr>';
            for ($i = 0; $i < 7 && $day <= $daysInMonth; $i++) {
              $dateKey = sprintf('%04d-%02d-%02d', $currentYear, $currentMonth, $day);
              $isToday = ($dateKey == $today);
              $dayTasks = isset($tasksByDate[$dateKey]) ? $tasksByDate[$dateKey] : [];
              $dayUrl = '?day=' . $dateKey . '&month=' . $currentMonth . '&year=' . $currentYear;
              
              echo '<td class="' . ($isToday ? 'today' : '') . ' calendar-day-cell" style="cursor: pointer;" onclick="window.location.href=\'' . htmlspecialchars($dayUrl) . '\'">';
              echo '<div class="day-number">' . $day . '</div>';
              
              if (!empty($dayTasks)) {
                echo '<div class="day-tasks">';
                $taskCount = 0;
                foreach ($dayTasks as $task) {
                  if ($taskCount < 3) {
                    $priorityClass = !empty($task['priority']) ? 'priority-' . $task['priority'] : '';
                    $taskText = htmlspecialchars($task['task_text']);
                    if (strlen($taskText) > 15) {
                      $taskText = substr($taskText, 0, 15) . '...';
                    }
                    
                    $timeDisplay = '';
                    if (!empty($task['deadline'])) {
                      $deadline_dt = new DateTime($task['deadline']);
                      $deadline_time = $deadline_dt->format('H:i:s');
                      if ($deadline_time !== '00:00:00' && $deadline_time !== '23:59:00') {
                        $timeDisplay = ' <span style="font-size: 11px; opacity: 0.7;">' . $deadline_dt->format('H:i') . '</span>';
                      }
                    }
                    
                    echo '<div class="calendar-task-item ' . $priorityClass . '">' . $taskText . $timeDisplay . '</div>';
                  }
                  $taskCount++;
                }
                if ($taskCount > 3) {
                  echo '<div class="calendar-task-more">+' . ($taskCount - 3) . ' vairāk</div>';
                }
                echo '</div>';
              }
              
              echo '</td>';
              $day++;
            }
            
            while ($i < 7) {
              echo '<td class="empty-day"></td>';
              $i++;
            }
            
            echo '</tr>';
          }
          ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

</body>

</html>

