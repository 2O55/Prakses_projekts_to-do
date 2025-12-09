<?php

function dbGetOne($conn, $sql, $types, $params)
{
  $stmt = $conn->prepare($sql);
  if (!$stmt) return null;

  if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
  }
  $stmt->execute();
  $result = $stmt->get_result();
  $data = $result ? $result->fetch_assoc() : null;
  $stmt->close();

  return $data;
}

function dbGetAll($conn, $sql, $types, $params)
{
  $stmt = $conn->prepare($sql);
  if (!$stmt) return [];

  if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
  }
  $stmt->execute();
  $result = $stmt->get_result();
  $data = [];
  if ($result) {
    while ($row = $result->fetch_assoc()) {
      $data[] = $row;
    }
  }
  $stmt->close();

  return $data;
}

function dbExecute($conn, $sql, $types, $params)
{
  $stmt = $conn->prepare($sql);
  if (!$stmt) return false;

  if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
  }

  if (!$stmt->execute()) {
    $stmt->close();
    return false;
  }

  $affected = $stmt->affected_rows;
  $stmt->close();

  return $affected;
}

function dbInsert($conn, $sql, $types, $params)
{
  $stmt = $conn->prepare($sql);
  if (!$stmt) return null;

  if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
  }
  $stmt->execute();
  $insert_id = $stmt->insert_id;
  $stmt->close();

  return $insert_id;
}

function dbExists($conn, $sql, $types, $params)
{
  $stmt = $conn->prepare($sql);
  if (!$stmt) return false;

  if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
  }
  $stmt->execute();
  $result = $stmt->get_result();
  $exists = ($result && $result->num_rows > 0);
  $stmt->close();

  return $exists;
}
