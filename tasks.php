<?php
ob_start();
session_start();
include 'db.php';
include 'db_helpers.php';
include 'tasks_functions.php';

if (!isset($_SESSION['user_id'])) {
  if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
    while (ob_get_level()) {
      ob_end_clean();
    }
    header('Content-Type: application/json');
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Nav autorizācijas']);
    exit;
  }
  header("Location: login.php");
  exit;
}

$user_id = $_SESSION['user_id'];

include 'tasks_handlers.php';

if (!isAjaxRequest()) {
  $params = getUrlParams();
  $sort_by = $params['sort'];
  $filter = $params['filter'];

  $sql = "SELECT * FROM tasks WHERE user_id = ?";

  if ($filter === 'completed') {
    $sql .= " AND completed_at IS NOT NULL";
  } elseif ($filter === 'overdue') {
    $sql .= " AND completed_at IS NULL AND deadline IS NOT NULL AND deadline < NOW()";
  } else {
    $sql .= " AND completed_at IS NULL AND (deadline IS NULL OR deadline >= NOW())";
  }

  switch ($sort_by) {
    case 'date':
      $sql .= " ORDER BY 
            CASE WHEN deadline IS NULL THEN 1 ELSE 0 END ASC,
            deadline ASC";
      break;
    case 'priority':
      $sql .= " ORDER BY 
            CASE priority WHEN 'red' THEN 1 WHEN 'orange' THEN 2 WHEN 'green' THEN 3 END ASC";
      break;
    case 'default':
    default:
      $sql .= " ORDER BY 
            CASE priority WHEN 'red' THEN 1 WHEN 'orange' THEN 2 WHEN 'green' THEN 3 END ASC,
            CASE WHEN deadline IS NULL THEN 0 ELSE 1 END ASC,
            deadline ASC";
      break;
  }

  $tasks = dbGetAll($conn, $sql, "i", [$user_id]);

  $subtasksByTask = [];
  if (!empty($tasks)) {
    $subtasks = dbGetAll($conn, "SELECT id, task_id, title, is_completed FROM subtasks WHERE user_id = ? ORDER BY is_completed ASC, id ASC", "i", [$user_id]);
    foreach ($subtasks as $sub) {
      $subtasksByTask[$sub['task_id']][] = $sub;
    }
  }

  $nearestTask = getNearestTask($conn, $user_id);

  $stats = dbGetOne($conn, "SELECT 
  COUNT(CASE WHEN completed_at IS NULL AND (deadline IS NULL OR deadline >= NOW()) THEN 1 END) as active_count,
  COUNT(CASE WHEN completed_at IS NOT NULL THEN 1 END) as completed_count,
  COUNT(CASE WHEN completed_at IS NULL AND deadline IS NOT NULL AND deadline < NOW() THEN 1 END) as incomplete_count
  FROM tasks WHERE user_id = ?", "i", [$user_id]);

  $activeCount = $stats['active_count'] ?? 0;
  $completedCount = $stats['completed_count'] ?? 0;
  $incompleteCount = $stats['incomplete_count'] ?? 0;

  $urlQuery = buildUrlWithSort();
  $fullQueryString = str_replace('tasks.php', '', $urlQuery);
  $fullQueryString = str_replace('?', '&', $fullQueryString);

  $incompleteTasks = dbGetAll($conn, "SELECT t.id, t.task_text, t.priority, t.deadline 
  FROM tasks t
  WHERE t.user_id = ? 
    AND t.completed_at IS NULL 
    AND t.deadline IS NOT NULL 
    AND t.deadline < NOW()
    AND NOT EXISTS (
      SELECT 1 FROM task_history th 
      WHERE th.task_id = t.id 
        AND th.user_id = t.user_id
        AND (
          (th.action_type = 'COMPLETED' AND th.description = 'Uzdevums pabeigts (no nepabeigtajiem)')
          OR (th.action_type = 'UPDATED' AND th.description = 'Uzdevums atstāts kā nepabeigts')
        )
    )
  ORDER BY t.deadline ASC", "i", [$user_id]);
?>

  <!DOCTYPE html>
  <html lang="lv">

  <head>
    <meta charset="UTF-8">
    <title>Mani uzdevumi</title>
    <link rel="stylesheet" href="style.css?v=<?php echo time(); ?>">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr/dist/l10n/lv.js"></script>
  </head>

  <body>
    <?php if (!empty($incompleteTasks) && empty($_GET['filter']) && empty($_GET['sort'])): ?>
      <div id="overdue-popup" class="overdue-popup-overlay">
        <div class="overdue-popup-modal">
          <div class="overdue-popup-header">
            <h3>⚠️ Nepabeigtie uzdevumi</h3>
            <button type="button" class="overdue-popup-close" id="close-overdue-popup">×</button>
          </div>
          <div class="overdue-popup-content">
            <div class="overdue-tasks-list">
              <?php foreach ($incompleteTasks as $incompleteTask): ?>
                <div class="overdue-task-item" data-task-id="<?php echo $incompleteTask['id']; ?>">
                  <div class="overdue-task-info">
                    <span class="priority-dot priority-<?php echo $incompleteTask['priority']; ?>"></span>
                    <span class="overdue-task-text"><?php echo htmlspecialchars($incompleteTask['task_text']); ?></span>
                    <span class="overdue-task-deadline">
                      📅 <?php
                          $deadline_ts = strtotime($incompleteTask['deadline']);
                          echo date("d/m/Y H:i", $deadline_ts);
                          ?>
                    </span>
                  </div>
                  <div class="overdue-task-actions">
                    <button type="button" class="btn-overdue btn-overdue-complete" data-action="complete" data-task-id="<?php echo $incompleteTask['id']; ?>">
                      ✅ Izpildīts
                    </button>
                    <button type="button" class="btn-overdue btn-overdue-missed" data-action="missed" data-task-id="<?php echo $incompleteTask['id']; ?>">
                      ⏸️ Nepabeigts
                    </button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <div class="container">
      <div id="current-time" class="current-time"></div>
      <h2>Mani uzdevumi</h2>

      <div class="stats-panel">
        <div class="stats-cards">
          <div class="stat-card stat-card-active">
            <div class="stat-icon stat-icon-active">⏰</div>
            <div class="stat-content">
              <p class="stat-label">Aktīvie uzdevumi</p>
              <p class="stat-value"><?php echo $activeCount; ?></p>
            </div>
          </div>

          <div class="stat-card stat-card-completed">
            <div class="stat-icon stat-icon-completed">✓</div>
            <div class="stat-content">
              <p class="stat-label">Pabeigtie</p>
              <p class="stat-value"><?php echo $completedCount; ?></p>
            </div>
          </div>

          <div class="stat-card stat-card-overdue">
            <div class="stat-icon stat-icon-overdue">⚠️</div>
            <div class="stat-content">
              <p class="stat-label">Nepabeigtie</p>
              <p class="stat-value"><?php echo $incompleteCount; ?></p>
            </div>
          </div>

          <div class="stat-card stat-card-deadline">
            <div class="stat-icon stat-icon-deadline">⚠️</div>
            <div class="stat-content">
              <p class="stat-label">Tuvākais uzdevums</p>
              <?php if ($nearestTask): ?>
                <p class="stat-value-small"><?php echo htmlspecialchars(mb_substr($nearestTask['task_text'], 0, 30)) . (mb_strlen($nearestTask['task_text']) > 30 ? '...' : ''); ?></p>
                <p class="stat-deadline-text">
                  <?php
                  $deadline = strtotime($nearestTask['deadline']);
                  echo date('d/m/Y H:i', $deadline);
                  ?>
                </p>
              <?php else: ?>
                <p class="stat-value-small">Nav</p>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>

      <form method="POST" action="" class="task-form">
        <div class="new-task-row">
          <input id="task-input" type="text" name="task_text" placeholder="Jauns uzdevums..." required>

          <div class="priority-selector">
            <input type="hidden" name="priority" id="priority-input" value="green">
            <span class="priority-dot priority-red" data-priority="red"></span>
            <span class="priority-dot priority-orange" data-priority="orange"></span>
            <span class="priority-dot priority-green active" data-priority="green"></span>
          </div>

          <input type="text" name="deadline" id="deadline-input" placeholder="Izvēlēties termiņu" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">
        </div>

        <button id="add-btn" type="submit" class="btn btn-primary">Pievienot</button>
      </form>

      <div class="view-toggle">
        <?php
        $viewParams = [];
        if ($filter !== 'active') $viewParams['filter'] = $filter;
        if ($sort_by !== 'default') $viewParams['sort'] = $sort_by;
        $viewQuery = !empty($viewParams) ? '?' . http_build_query($viewParams) : '';
        ?>
        <a href="tasks.php<?php echo $viewQuery; ?>"
          class="view-btn active">
          📋 Saraksts
        </a>
        <a href="calendar.php<?php echo $viewQuery; ?>"
          class="view-btn">
          📅 Kalendārs
        </a>
      </div>

      <div class="filter-sort-controls">
        <div class="filter-tabs">
          <a href="?filter=active<?php echo $sort_by !== 'default' ? '&sort=' . rawurlencode($sort_by) : ''; ?>"
            class="filter-tab <?php echo $filter === 'active' ? 'active' : ''; ?>">
            Aktīvie
          </a>
          <a href="?filter=overdue<?php echo $sort_by !== 'default' ? '&sort=' . rawurlencode($sort_by) : ''; ?>"
            class="filter-tab <?php echo $filter === 'overdue' ? 'active' : ''; ?>">
            Nepabeigtie
          </a>
          <a href="?filter=completed<?php echo $sort_by !== 'default' ? '&sort=' . rawurlencode($sort_by) : ''; ?>"
            class="filter-tab <?php echo $filter === 'completed' ? 'active' : ''; ?>">
            Pabeigtie
          </a>
        </div>
        <div class="sort-controls">
          <label for="sort-select">Sortēt pēc:</label>
          <select id="sort-select" name="sort" class="sort-select">
            <option value="default" <?php echo $sort_by === 'default' ? 'selected' : ''; ?>>Prioritāte, tad datums</option>
            <option value="date" <?php echo $sort_by === 'date' ? 'selected' : ''; ?>>Pēc tuvākā datuma</option>
            <option value="priority" <?php echo $sort_by === 'priority' ? 'selected' : ''; ?>>Pēc prioritātes</option>
          </select>
        </div>
      </div>

      <ul class="task-list">

        <?php foreach ($tasks as $row): ?>
          <li class="task-item priority-<?php echo $row['priority']; ?>">

            <?php if (isset($_GET['edit']) && $_GET['edit'] == $row['id']): ?>
              <form method="POST" action="" class="task-edit-form">
                <input type="hidden" name="edit_id" value="<?php echo $row['id']; ?>">

                <div class="edit-task-row">
                  <input type="text" name="edited_text" value="<?php echo htmlspecialchars($row['task_text']); ?>" required>
                  <input type="text" name="edited_deadline" id="edited-deadline-<?php echo $row['id']; ?>" value="<?php echo $row['deadline'] ? date('Y-m-d H:i', strtotime($row['deadline'])) : ''; ?>" placeholder="Izvēlēties termiņu" style="padding: 8px; border: 1px solid #ddd; border-radius: 4px;">

                  <div class="priority-selector">
                    <input type="hidden" name="edited_priority" id="edited-priority-<?php echo $row['id']; ?>" value="<?php echo $row['priority']; ?>">
                    <span class="priority-dot priority-red <?php echo $row['priority'] === 'red' ? 'active' : ''; ?>"></span>
                    <span class="priority-dot priority-orange <?php echo $row['priority'] === 'orange' ? 'active' : ''; ?>"></span>
                    <span class="priority-dot priority-green <?php echo $row['priority'] === 'green' ? 'active' : ''; ?>"></span>
                  </div>
                </div>
                <button type="submit" name="save_edit" class="btn btn-primary">Saglabāt</button>
              </form>
            <?php else: ?>
              <div class="task-main">
                <div class="task-primary">
                  <span class="priority-dot priority-<?php echo $row['priority']; ?>"></span>
                  <?php
                  $status = getTaskStatus($row, $filter);
                  ?>
                  <span class="task-text <?php echo $status['task_class']; ?>">
                    <?php echo htmlspecialchars($row['task_text']); ?>
                    <?php if ($status['overdue'] && !$status['completed']): ?>
                      <span class="overdue-label">⚠️ Nepabeigts</span>
                    <?php endif; ?>
                  </span>

                  <?php if ($row['deadline']): ?>
                    <span class="task-deadline">📅 <?php
                                                    $deadline_dt = new DateTime($row['deadline']);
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

                <?php
                $can_view_subtasks = !$status['completed'] && !$status['overdue'] && !$status['incomplete_filter'];
                ?>
                <?php if (!empty($subtasksByTask[$row['id']]) && $can_view_subtasks): ?>
                  <div class="subtasks-wrapper">
                    <ul class="subtask-list">
                      <?php foreach ($subtasksByTask[$row['id']] as $subtask): ?>
                        <li class="subtask-item <?php echo $subtask['is_completed'] ? 'completed' : ''; ?>">
                          <label class="subtask-checkbox-label">
                            <input type="checkbox" class="subtask-checkbox"
                              <?php echo $subtask['is_completed'] ? 'checked' : ''; ?>
                              onchange="window.location.href='?<?php echo $subtask['is_completed'] ? 'reopen' : 'complete'; ?>_subtask=<?php echo $subtask['id']; ?><?php echo $fullQueryString; ?>'">
                            <span class="subtask-text"><?php echo htmlspecialchars($subtask['title']); ?></span>
                          </label>
                          <div class="subtask-actions">
                            <a class="icon-btn icon-mini" href="?delete_subtask=<?php echo $subtask['id']; ?><?php echo $fullQueryString; ?>" title="Dzēst apakšuzdevumu">🗑️</a>
                          </div>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  </div>
                <?php endif; ?>

                <?php
                $can_add_subtasks = !$status['completed'] && !$status['overdue'] && !$status['incomplete_filter'];
                ?>
                <?php if ($can_add_subtasks): ?>
                  <div id="subtask-form-<?php echo $row['id']; ?>" class="subtask-form-container collapsed">
                    <form method="POST" action="" class="subtask-form">
                      <input type="hidden" name="subtask_action" value="add">
                      <input type="hidden" name="parent_task_id" value="<?php echo $row['id']; ?>">
                      <div class="subtask-input-row">
                        <input type="text" name="subtask_text" placeholder="Jauns apakšuzdevums..." required>
                        <button type="submit" class="subtask-add-btn">Pievienot</button>
                      </div>
                    </form>
                  </div>
                <?php endif; ?>
              </div>

              <div class="task-actions">
                <?php if (!$status['completed'] && !$status['overdue'] && !$status['incomplete_filter']): ?>
                  <a class="icon-btn" href="?complete=<?php echo $row['id']; ?><?php echo $fullQueryString; ?>">✅</a>
                  <a class="icon-btn" href="?edit=<?php echo $row['id']; ?><?php echo $fullQueryString; ?>">✏️</a>
                <?php endif; ?>
                <?php if ($can_add_subtasks): ?>
                  <a
                    href="#"
                    class="icon-btn subtask-toggle"
                    data-target="subtask-form-<?php echo $row['id']; ?>"
                    data-open-icon="🧩"
                    data-close-icon="🔻"
                    title="Atvērt apakšuzdevumus"
                    role="button">
                    🧩
                  </a>
                <?php endif; ?>
                <a class="icon-btn" href="?delete=<?php echo $row['id']; ?><?php echo $fullQueryString; ?>">🗑️</a>
              </div>
            <?php endif; ?>

          </li>
        <?php endforeach; ?>

      </ul>

      <div style="display: flex; gap: 12px; margin-top: 20px;">
        <a href="report.php" class="back-link" style="background: linear-gradient(135deg, #2563eb, #1d4ed8);">📊 Atskaite</a>
        <a href="index.php" class="back-link">⬅ Atpakaļ</a>
      </div>
    </div>

    <script>
      document.addEventListener("DOMContentLoaded", () => {
        const overduePopup = document.getElementById('overdue-popup');
        const closeOverduePopupBtn = document.getElementById('close-overdue-popup');

        if (overduePopup) {
          overduePopup.classList.remove('hidden');

          if (closeOverduePopupBtn) {
            closeOverduePopupBtn.addEventListener('click', () => {
              overduePopup.classList.add('hidden');
            });
          }

          overduePopup.addEventListener('click', (e) => {
            if (e.target === overduePopup) {
              overduePopup.classList.add('hidden');
            }
          });

          document.querySelectorAll('.btn-overdue').forEach(btn => {
            btn.addEventListener('click', async function() {
              const taskId = this.dataset.taskId;
              const action = this.dataset.action;
              const taskItem = this.closest('.overdue-task-item');

              if (!taskId || !action) return;

              this.disabled = true;
              const originalText = this.textContent;
              this.textContent = '⏳ Apstrādā...';

              try {
                const formData = new FormData();
                formData.append('incomplete_action', action);
                formData.append('task_id', taskId);

                const data = await ajaxRequest('tasks.php', {
                  method: 'POST',
                  body: formData
                });

                if (data.success) {
                  taskItem.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                  taskItem.style.opacity = '0';
                  taskItem.style.transform = 'translateX(-20px)';

                  setTimeout(() => {
                    taskItem.remove();

                    const remainingTasks = document.querySelectorAll('.overdue-task-item');
                    if (remainingTasks.length === 0) {
                      setTimeout(() => {
                        overduePopup.style.transition = 'opacity 0.3s ease';
                        overduePopup.style.opacity = '0';
                        setTimeout(() => {
                          overduePopup.classList.add('hidden');
                          overduePopup.style.opacity = '';
                          window.location.reload();
                        }, 300);
                      }, 200);
                    } else {
                      setTimeout(() => {
                        window.location.reload();
                      }, 300);
                    }
                  }, 300);
                } else {
                  alert(data.message || 'Kļūda apstrādājot uzdevumu');
                  this.disabled = false;
                  this.textContent = action === 'complete' ? '✅ Izpildīts' : '⏸️ Nepabeigts';
                }
              } catch (error) {
                console.error('Error:', error);
                alert('Kļūda savienojumā ar serveri');
                this.disabled = false;
                this.textContent = action === 'complete' ? '✅ Izpildīts' : '⏸️ Nepabeigts';
              }
            });
          });
        }

        const sortSelect = document.getElementById('sort-select');
        if (sortSelect) {
          sortSelect.addEventListener('change', function() {
            const sortValue = this.value;
            const urlParams = new URLSearchParams(window.location.search);
            urlParams.set('sort', sortValue);
            const currentFilter = urlParams.get('filter') || 'active';
            if (currentFilter !== 'active') {
              urlParams.set('filter', currentFilter);
            }
            urlParams.delete('edit');
            window.location.href = 'tasks.php?' + urlParams.toString();
          });
        }

        document.querySelectorAll('.priority-dot').forEach(dot => {
          dot.addEventListener("click", function() {
            const selector = this.closest('.priority-selector');
            if (!selector) {
              return;
            }

            const input = selector.querySelector('input[type="hidden"]');
            input.value = this.classList.contains("priority-red") ? "red" :
              this.classList.contains("priority-orange") ? "orange" : "green";

            selector.querySelectorAll('.priority-dot').forEach(d => d.classList.remove("active"));
            this.classList.add("active");
          });
        });

        document.querySelectorAll('.subtask-toggle').forEach(btn => {
          const openIcon = btn.dataset.openIcon || '🧩';
          const closeIcon = btn.dataset.closeIcon || '🔻';

          btn.addEventListener('click', (event) => {
            event.preventDefault();
            const targetId = btn.dataset.target;
            const panel = document.getElementById(targetId);
            if (!panel) return;

            const isCollapsed = panel.classList.toggle('collapsed');
            if (isCollapsed) {
              btn.classList.remove('open');
              btn.textContent = openIcon;
              btn.title = 'Atvērt apakšuzdevumus';
            } else {
              btn.classList.add('open');
              btn.textContent = closeIcon;
              btn.title = 'Aizvērt apakšuzdevumus';
            }
          });
        });

        flatpickr("#deadline-input", {
          enableTime: true,
          dateFormat: "Y-m-d H:i",
          time_24hr: true,
          locale: "lv",
          allowInput: true
        });

        document.querySelectorAll('[id^="edited-deadline-"]').forEach(input => {
          flatpickr(input, {
            enableTime: true,
            dateFormat: "Y-m-d H:i",
            time_24hr: true,
            locale: "lv",
            allowInput: true
          });
        });

        function updateTime() {
          const timeElement = document.getElementById('current-time');
          if (timeElement) {
            const now = new Date();
            const hours = String(now.getHours()).padStart(2, '0');
            const minutes = String(now.getMinutes()).padStart(2, '0');
            const seconds = String(now.getSeconds()).padStart(2, '0');
            timeElement.textContent = `${hours}:${minutes}:${seconds}`;
          }
        }

        updateTime();
        setInterval(updateTime, 1000);

        async function ajaxRequest(url, options = {}) {
          try {
            console.log('AJAX pieprasījums:', url, options);
            const response = await fetch(url, {
              method: options.method || 'GET',
              headers: {
                'X-Requested-With': 'XMLHttpRequest',
                ...options.headers
              },
              body: options.body
            });

            console.log('Servera atbilde:', response.status, response.statusText);
            const contentType = response.headers.get('content-type');
            console.log('Content-Type:', contentType);

            const text = await response.text();
            console.log('Atbildes teksts:', text.substring(0, 200));

            if (!contentType || !contentType.includes('application/json')) {
              console.error('Nav JSON atbilde! Teksts:', text);
              return {
                success: false,
                message: 'Serveris atgrieza HTML, nevis JSON'
              };
            }

            return JSON.parse(text);
          } catch (error) {
            console.error('AJAX kļūda:', error);
            return {
              success: false,
              message: 'Kļūda savienojumā: ' + error.message
            };
          }
        }

        async function performAction(url) {
          const data = await ajaxRequest(url);
          if (data.success) {
            window.location.reload();
          } else {
            alert(data.message || 'Kļūda');
          }
        }

        document.querySelectorAll('a.icon-btn[href*="complete="], a.icon-btn[href*="delete="], a.icon-btn[href*="reopen="], a.icon-btn[href*="complete_subtask="], a.icon-btn[href*="reopen_subtask="], a.icon-btn[href*="delete_subtask="]').forEach(link => {
          link.addEventListener('click', function(e) {
            e.preventDefault();
            const url = this.getAttribute('href');
            if (url && url !== '#') {
              performAction(url);
            }
          });
        });

        const taskForm = document.querySelector('.task-form');
        if (taskForm) {
          taskForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            const data = await ajaxRequest('tasks.php', {
              method: 'POST',
              body: formData
            });
            if (data.success) {
              window.location.reload();
            } else {
              alert(data.message || 'Kļūda');
            }
          });
        }

        document.querySelectorAll('.task-edit-form').forEach(form => {
          form.addEventListener('submit', async function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            const submitButton = this.querySelector('button[type="submit"][name="save_edit"]');
            if (submitButton) {
              formData.append('save_edit', '1');
            }
            console.log('Nosūta POST datus:', Array.from(formData.entries()));
            const data = await ajaxRequest('tasks.php', {
              method: 'POST',
              body: formData
            });
            if (data.success) {
              window.location.reload();
            } else {
              alert(data.message || 'Kļūda');
            }
          });
        });

        document.querySelectorAll('.subtask-form').forEach(form => {
          form.addEventListener('submit', async function(e) {
            e.preventDefault();
            const formData = new FormData(this);
            const data = await ajaxRequest('tasks.php', {
              method: 'POST',
              body: formData
            });
            if (data.success) {
              window.location.reload();
            } else {
              alert(data.message || 'Kļūda');
            }
          });
        });
      });
    </script>


  </body>

  </html>
<?php
}
?>