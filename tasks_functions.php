<?php

function isAjaxRequest()
{
  $header = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
  $isAjax = !empty($header) && strtolower($header) == 'xmlhttprequest';
  
  error_log("isAjaxRequest: " . ($isAjax ? 'TRUE' : 'FALSE') . ", HTTP_X_REQUESTED_WITH='" . $header . "', REQUEST_METHOD=" . ($_SERVER['REQUEST_METHOD'] ?? 'nav'));
  
  if (function_exists('getallheaders')) {
    $allHeaders = getallheaders();
    error_log("All headers: " . print_r($allHeaders, true));
  }
  
  return $isAjax;
}

function sendJsonResponse($success, $message = '', $data = [])
{
  error_log("sendJsonResponse: Sākums, ob_level=" . ob_get_level());
  
  while (ob_get_level()) {
    $content = ob_get_contents();
    if (!empty($content)) {
      error_log("sendJsonResponse: Buffer saturs (" . strlen($content) . " baiti): " . substr($content, 0, 200));
    }
    ob_end_clean();
  }
  
  error_log("sendJsonResponse: success=$success, message=$message");
  
  if (headers_sent($file, $line)) {
    error_log("sendJsonResponse: Headers jau nosūtīti! Fails: $file, rinda: $line");
  }
  
  header('Content-Type: application/json; charset=utf-8');
  http_response_code($success ? 200 : 400);
  
  $response = [
    'success' => $success,
    'message' => $message,
    'data' => $data
  ];
  
  error_log("sendJsonResponse: JSON=" . json_encode($response));
  
  echo json_encode($response, JSON_UNESCAPED_UNICODE);
  exit;
}

function formatTaskState($task)
{
  if (empty($task) || !is_array($task)) {
    return '';
  }

  return !empty($task['task_text']) ? trim($task['task_text']) : '';
}

function getPriorityLabel($priority)
{
  $labels = [
    'red' => 'Augsta',
    'orange' => 'Vidēja',
    'green' => 'Zema',
  ];
  return $labels[$priority] ?? $priority;
}

function getActionTypeLabel($action_type)
{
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

function addTaskHistory($conn, $task_id, $user_id, $action_type, $old_text = null, $new_text = null, $description = null, $priority = null, $deadline = null)
{
  dbInsert($conn, "INSERT INTO task_history (task_id, user_id, action_type, old_text, new_text, description, priority, deadline, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())", "iissssss", [$task_id, $user_id, $action_type, $old_text, $new_text, $description, $priority, $deadline]);
}

function userOwnsTask($conn, $task_id, $user_id)
{
  if (empty($task_id)) {
    return false;
  }
  return dbExists($conn, "SELECT id FROM tasks WHERE id = ? AND user_id = ?", "ii", [$task_id, $user_id]);
}

function fetchSubtaskForUser($conn, $subtask_id, $user_id)
{
  $sql = "SELECT subtasks.* FROM subtasks 
            INNER JOIN tasks ON subtasks.task_id = tasks.id
            WHERE subtasks.id = ? AND tasks.user_id = ?";
  return dbGetOne($conn, $sql, "ii", [$subtask_id, $user_id]);
}

function getTaskStatus($task, $filter = 'active')
{
  $is_completed = !empty($task['completed_at']);
  $is_overdue = false;
  if (!$is_completed && !empty($task['deadline'])) {
    $deadline_dt = new DateTime($task['deadline']);
    $is_overdue = $deadline_dt < new DateTime();
  }
  $is_incomplete_filter = ($filter === 'overdue');
  return [
    'completed' => $is_completed,
    'overdue' => $is_overdue,
    'incomplete_filter' => $is_incomplete_filter,
    'task_class' => ($is_completed || $is_overdue || $is_incomplete_filter) ? 'task-completed' : ''
  ];
}

function getUrlParams()
{
  return [
    'sort' => $_GET['sort'] ?? 'default',
    'filter' => $_GET['filter'] ?? 'active'
  ];
}

function buildUrlWithSort($sort_by = null, $filter = null)
{
  $params = getUrlParams();
  if ($sort_by !== null) $params['sort'] = $sort_by;
  if ($filter !== null) $params['filter'] = $filter;

  $query = [];
  if ($params['sort'] !== 'default') $query[] = 'sort=' . rawurlencode($params['sort']);
  if ($params['filter'] !== 'active') $query[] = 'filter=' . rawurlencode($params['filter']);

  return 'tasks.php' . (!empty($query) ? '?' . implode('&', $query) : '');
}

function getNearestTask($conn, $user_id)
{
  $sql = "SELECT id, task_text, priority, deadline 
          FROM tasks 
          WHERE user_id = ? 
            AND completed_at IS NULL 
            AND deadline IS NOT NULL 
            AND deadline >= NOW()
          ORDER BY 
            CASE WHEN DATE(deadline) = CURDATE() THEN 0 ELSE 1 END ASC,
            deadline ASC,
            CASE priority WHEN 'red' THEN 1 WHEN 'orange' THEN 2 WHEN 'green' THEN 3 END ASC
          LIMIT 1";

  return dbGetOne($conn, $sql, "i", [$user_id]);
}

