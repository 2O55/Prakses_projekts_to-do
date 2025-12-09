<?php

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['subtask_action'])) {
  $params = getUrlParams();
  $parent_task_id = isset($_POST['parent_task_id']) ? (int)$_POST['parent_task_id'] : 0;

  if (!userOwnsTask($conn, $parent_task_id, $user_id)) {
    header("Location: " . buildUrlWithSort());
    exit;
  }

  $taskData = dbGetOne($conn, "SELECT completed_at, deadline, priority FROM tasks WHERE id = ? AND user_id = ?", "ii", [$parent_task_id, $user_id]);

  $is_completed = !empty($taskData['completed_at']);

  $is_overdue = false;
  if ($taskData && empty($taskData['completed_at']) && !empty($taskData['deadline'])) {
    $deadline_ts = strtotime($taskData['deadline']);
    $is_overdue = $deadline_ts < time();
  }

  if ($is_completed || $is_overdue) {
    if (isAjaxRequest()) {
      sendJsonResponse(false, $is_completed ? 'Pabeigtiem uzdevumiem nevar pievienot apakšuzdevumus' : 'Nepabeigtiem uzdevumiem nevar pievienot apakšuzdevumus');
    }
    header("Location: " . buildUrlWithSort());
    exit;
  }

  if ($_POST['subtask_action'] === 'add') {
    $subtask_text = trim($_POST['subtask_text'] ?? '');
    if ($subtask_text !== '') {
      $subtask_id = dbInsert($conn, "INSERT INTO subtasks (task_id, user_id, title) VALUES (?, ?, ?)", "iis", [$parent_task_id, $user_id, $subtask_text]);

      addTaskHistory(
        $conn,
        $parent_task_id,
        $user_id,
        'SUBTASK_ADDED',
        null,
        $subtask_text,
        'Apakšuzdevums izveidots',
        $taskData['priority'] ?? null,
        $taskData['deadline'] ?? null
      );
    }

    if (isAjaxRequest()) {
      sendJsonResponse(true, 'Apakšuzdevums pievienots', ['subtask_id' => $subtask_id ?? null]);
    }
  }

  if (isAjaxRequest()) {
    sendJsonResponse(true, 'Darbība veikta');
  }

  header("Location: " . buildUrlWithSort());
  exit;
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['task_text']) && !isset($_POST['edit_id'])) {
  $task_text = trim($_POST['task_text']);
  $priority = $_POST['priority'];
  $deadline = !empty($_POST["deadline"]) ? $_POST["deadline"] . ':00' : null;

  if (!empty($task_text)) {
    $task_id = dbInsert($conn, "INSERT INTO tasks (user_id, task_text, priority, deadline) VALUES (?, ?, ?, ?)", "isss", [$user_id, $task_text, $priority, $deadline]);
    if ($task_id) {
      $formattedNew = formatTaskState(['task_text' => $task_text]);
      addTaskHistory($conn, $task_id, $user_id, 'CREATED', null, $formattedNew, 'Uzdevums izveidots', $priority, $deadline);

      if (isAjaxRequest()) {
        sendJsonResponse(true, 'Uzdevums izveidots', ['task_id' => $task_id]);
      }
    }
  }
  
  if (isAjaxRequest()) {
    sendJsonResponse(true, 'Darbība veikta');
  }
  
  header("Location: " . buildUrlWithSort());
  exit;
}

if (isset($_GET['delete'])) {
  $task_id = (int)$_GET['delete'];
  $deletedTask = dbGetOne($conn, "SELECT task_text, priority, deadline FROM tasks WHERE id = ? AND user_id = ?", "ii", [$task_id, $user_id]);

  if ($deletedTask) {
    $formattedOld = $deletedTask['task_text'] ?? '';
    addTaskHistory(
      $conn,
      $task_id,
      $user_id,
      'DELETED',
      $formattedOld,
      null,
      'Uzdevums dzēsts',
      $deletedTask['priority'] ?? null,
      $deletedTask['deadline'] ?? null
    );
  }

  dbExecute($conn, "DELETE FROM tasks WHERE id = ? AND user_id = ?", "ii", [$task_id, $user_id]);

  if (isAjaxRequest()) {
    sendJsonResponse(true, 'Uzdevums dzēsts', ['task_id' => $task_id]);
  }

  header("Location: " . buildUrlWithSort());
  exit;
}

if (isset($_GET['complete'])) {
  $task_id = (int)$_GET['complete'];

  $taskData = dbGetOne($conn, "SELECT task_text, priority, deadline, completed_at FROM tasks WHERE id = ? AND user_id = ?", "ii", [$task_id, $user_id]);

  if ($taskData && empty($taskData['completed_at'])) {
    $affected = dbExecute($conn, "UPDATE tasks SET completed_at = NOW() WHERE id = ? AND user_id = ?", "ii", [$task_id, $user_id]);

    if ($affected > 0) {
      $oldState = formatTaskState($taskData);
      $newState = formatTaskState($taskData);

      addTaskHistory(
        $conn,
        $task_id,
        $user_id,
        'COMPLETED',
        $oldState,
        $newState,
        'Uzdevums pabeigts',
        $taskData['priority'] ?? null,
        $taskData['deadline'] ?? null
      );
    }
  }

  if (isAjaxRequest()) {
    sendJsonResponse(true, 'Uzdevums pabeigts', ['task_id' => $task_id]);
  }

  header("Location: " . buildUrlWithSort());
  exit;
}

if (isset($_GET['reopen'])) {
  $task_id = (int)$_GET['reopen'];

  $taskData = dbGetOne($conn, "SELECT task_text, priority, deadline, completed_at FROM tasks WHERE id = ? AND user_id = ?", "ii", [$task_id, $user_id]);

  if ($taskData && !empty($taskData['completed_at'])) {
    $affected = dbExecute($conn, "UPDATE tasks SET completed_at = NULL WHERE id = ? AND user_id = ?", "ii", [$task_id, $user_id]);

    if ($affected > 0) {
      $oldState = formatTaskState($taskData);
      $newState = formatTaskState($taskData);

      addTaskHistory(
        $conn,
        $task_id,
        $user_id,
        'REOPENED',
        $oldState,
        $newState,
        'Uzdevums atkal atvērts',
        $taskData['priority'] ?? null,
        $taskData['deadline'] ?? null
      );
    }
  }

  if (isAjaxRequest()) {
    sendJsonResponse(true, 'Uzdevums atkal atvērts', ['task_id' => $task_id]);
  }

  header("Location: " . buildUrlWithSort());
  exit;
}

if (isset($_GET['complete_subtask'])) {
  $subtask_id = (int)$_GET['complete_subtask'];
  $subtask = fetchSubtaskForUser($conn, $subtask_id, $user_id);

  if ($subtask && (int)$subtask['is_completed'] === 0) {
    dbExecute($conn, "UPDATE subtasks SET is_completed = 1, completed_at = NOW() WHERE id = ?", "i", [$subtask_id]);

    $taskData = dbGetOne($conn, "SELECT priority, deadline FROM tasks WHERE id = ?", "i", [$subtask['task_id']]);

    addTaskHistory(
      $conn,
      $subtask['task_id'],
      $user_id,
      'SUBTASK_COMPLETED',
      $subtask['title'],
      null,
      'Apakšuzdevums pabeigts',
      $taskData['priority'] ?? null,
      $taskData['deadline'] ?? null
    );

    if (isAjaxRequest()) {
      sendJsonResponse(true, 'Apakšuzdevums pabeigts', ['subtask_id' => $subtask_id]);
    }
  }

  if (isAjaxRequest()) {
    sendJsonResponse(true, 'Darbība veikta');
  }

  header("Location: " . buildUrlWithSort());
  exit;
}

if (isset($_GET['reopen_subtask'])) {
  $subtask_id = (int)$_GET['reopen_subtask'];
  $subtask = fetchSubtaskForUser($conn, $subtask_id, $user_id);

  if ($subtask && (int)$subtask['is_completed'] === 1) {
    dbExecute($conn, "UPDATE subtasks SET is_completed = 0, completed_at = NULL WHERE id = ?", "i", [$subtask_id]);

    $taskData = dbGetOne($conn, "SELECT priority, deadline FROM tasks WHERE id = ?", "i", [$subtask['task_id']]);

    addTaskHistory(
      $conn,
      $subtask['task_id'],
      $user_id,
      'SUBTASK_REOPENED',
      $subtask['title'],
      null,
      'Apakšuzdevums atkal atvērts',
      $taskData['priority'] ?? null,
      $taskData['deadline'] ?? null
    );

    if (isAjaxRequest()) {
      sendJsonResponse(true, 'Apakšuzdevums atkal atvērts', ['subtask_id' => $subtask_id]);
    }
  }

  if (isAjaxRequest()) {
    sendJsonResponse(true, 'Darbība veikta');
  }

  header("Location: " . buildUrlWithSort());
  exit;
}

if (isset($_GET['delete_subtask'])) {
  $subtask_id = (int)$_GET['delete_subtask'];
  $subtask = fetchSubtaskForUser($conn, $subtask_id, $user_id);

  if ($subtask) {
    dbExecute($conn, "DELETE FROM subtasks WHERE id = ?", "i", [$subtask_id]);

    $taskData = dbGetOne($conn, "SELECT priority, deadline FROM tasks WHERE id = ?", "i", [$subtask['task_id']]);

    addTaskHistory(
      $conn,
      $subtask['task_id'],
      $user_id,
      'SUBTASK_DELETED',
      $subtask['title'],
      null,
      'Apakšuzdevums dzēsts',
      $taskData['priority'] ?? null,
      $taskData['deadline'] ?? null
    );

    if (isAjaxRequest()) {
      sendJsonResponse(true, 'Apakšuzdevums dzēsts', ['subtask_id' => $subtask_id]);
    }
  }

  if (isAjaxRequest()) {
    sendJsonResponse(true, 'Darbība veikta');
  }

  header("Location: " . buildUrlWithSort());
  exit;
}

error_log('DEBUG: Visi POST atslēgas: ' . implode(', ', array_keys($_POST)));
error_log('DEBUG: isset($_POST[\'save_edit\']): ' . (isset($_POST['save_edit']) ? 'TRUE' : 'FALSE'));
error_log('DEBUG: isset($_POST[\'edit_id\']): ' . (isset($_POST['edit_id']) ? 'TRUE' : 'FALSE'));

if (isset($_POST['save_edit'])) {
  error_log('REDIĢĒŠANA: Sākums');
  error_log('POST dati: ' . print_r($_POST, true));
  error_log('isAjaxRequest: ' . (isAjaxRequest() ? 'TRUE' : 'FALSE'));
  error_log('HTTP_X_REQUESTED_WITH: ' . ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? 'nav'));
  error_log('Output buffer level: ' . ob_get_level());
  
  $edit_id = (int)$_POST['edit_id'];
  $new_text = trim($_POST['edited_text']);
  $new_priority = $_POST['edited_priority'];
  $new_deadline = !empty($_POST["edited_deadline"]) ? $_POST["edited_deadline"] . ':00' : null;
  
  error_log("REDIĢĒŠANA: edit_id=$edit_id, new_text=$new_text, priority=$new_priority");

  if (!userOwnsTask($conn, $edit_id, $user_id)) {
    if (isAjaxRequest()) {
      sendJsonResponse(false, 'Nav tiesību rediģēt šo uzdevumu');
    }
    header("Location: " . buildUrlWithSort());
    exit;
  }

  $originalTask = dbGetOne($conn, "SELECT task_text, priority, deadline FROM tasks WHERE id = ? AND user_id = ?", "ii", [$edit_id, $user_id]);

  if (!$originalTask) {
    if (isAjaxRequest()) {
      sendJsonResponse(false, 'Uzdevums nav atrasts');
    }
    header("Location: " . buildUrlWithSort());
    exit;
  }

  $affected = dbExecute($conn, "UPDATE tasks SET task_text = ?, priority = ?, deadline = ? WHERE id = ? AND user_id = ?", "sssii", [$new_text, $new_priority, $new_deadline, $edit_id, $user_id]);
  
  error_log("REDIĢĒŠANA: UPDATE rezultāts: affected=$affected");
  if ($conn->error) {
    error_log("REDIĢĒŠANA: Datubāzes kļūda: " . $conn->error);
  }

  if ($affected === false) {
    error_log("REDIĢĒŠANA: UPDATE neizdevās!");
    if (isAjaxRequest()) {
      sendJsonResponse(false, 'Kļūda saglabājot izmaiņas: ' . ($conn->error ?? 'Nezināma kļūda'));
    }
    header("Location: " . buildUrlWithSort());
    exit;
  }
  
  error_log("REDIĢĒŠANA: UPDATE veiksmīgs, affected=$affected");

  if ($originalTask) {
    $oldState = $originalTask['task_text'] ?? '';
    $newState = $new_text;

    try {
      addTaskHistory(
        $conn,
        $edit_id,
        $user_id,
        'UPDATED',
        $oldState,
        $newState,
        'Uzdevums rediģēts',
        $new_priority,
        $new_deadline
      );
      error_log("REDIĢĒŠANA: Vēsture pievienota");
    } catch (Exception $e) {
      error_log("REDIĢĒŠANA: Vēstures kļūda: " . $e->getMessage());
    }
  }

  if (isAjaxRequest()) {
    error_log("REDIĢĒŠANA: Nosūta JSON atbildi");
    sendJsonResponse(true, 'Uzdevums rediģēts', ['task_id' => $edit_id]);
  }
  
  error_log("REDIĢĒŠANA: Beigas");
  header("Location: " . buildUrlWithSort());
  exit;
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['incomplete_action'])) {
  $task_id = (int)($_POST['task_id'] ?? 0);
  $action = $_POST['incomplete_action'];

  if (!userOwnsTask($conn, $task_id, $user_id)) {
    sendJsonResponse(false, 'Nav tiesību veikt šo darbību');
  }

  $taskData = dbGetOne($conn, "SELECT task_text, priority, deadline, completed_at FROM tasks WHERE id = ? AND user_id = ?", "ii", [$task_id, $user_id]);

  if (!$taskData) {
    sendJsonResponse(false, 'Uzdevums nav atrasts');
  }

  if ($action === 'complete') {
    $affected = dbExecute($conn, "UPDATE tasks SET completed_at = NOW() WHERE id = ? AND user_id = ?", "ii", [$task_id, $user_id]);

    if ($affected > 0) {
      $oldState = formatTaskState($taskData);
      $newState = formatTaskState($taskData);

      addTaskHistory(
        $conn,
        $task_id,
        $user_id,
        'COMPLETED',
        $oldState,
        $newState,
        'Uzdevums pabeigts (no nepabeigtajiem)',
        $taskData['priority'] ?? null,
        $taskData['deadline'] ?? null
      );

      sendJsonResponse(true, 'Uzdevums atzīmēts kā pabeigts', ['task_id' => $task_id]);
    } else {
      sendJsonResponse(false, 'Neizdevās atjaunināt uzdevumu');
    }
  } elseif ($action === 'missed') {
    $formattedOld = formatTaskState($taskData);
    addTaskHistory(
      $conn,
      $task_id,
      $user_id,
      'UPDATED',
      $formattedOld,
      $formattedOld,
      'Uzdevums atstāts kā nepabeigts',
      $taskData['priority'] ?? null,
      $taskData['deadline'] ?? null
    );

    sendJsonResponse(true, 'Uzdevums atstāts kā nepabeigts', ['task_id' => $task_id]);
  } else {
    sendJsonResponse(false, 'Nederīga darbība');
  }
}

