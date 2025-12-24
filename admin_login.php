<?php
/**
 * 管理员独立登录页（与普通用户解耦）
 * 仅允许 role = admin 的账号登录成功
 */
session_start();
require_once __DIR__ . '/config/db.php';
$conn = get_db_connection();

// 若已登录且为管理员，直接跳转后台
if (!empty($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header('Location: admin.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username = trim($_POST['username'] ?? '');
  $password = trim($_POST['password'] ?? '');
  if ($username === '' || $password === '') {
    $error = '请输入用户名和密码';
  } else {
    $stmt = $conn->prepare('SELECT id, username, role, password_hash FROM users WHERE username = ? AND role = "admin" LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $res = $stmt->get_result();
    $user = $res ? $res->fetch_assoc() : null;
    $stmt->close();

    if (!$user) {
      $error = '管理员账号不存在或角色不匹配';
    } else {
      $hash = $user['password_hash'];
      $ok = password_verify($password, $hash);
      if (!$ok && $password === $hash) {
        $ok = true;
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $conn->prepare('UPDATE users SET password_hash=? WHERE id=?');
        $upd->bind_param('si', $newHash, $user['id']);
        $upd->execute();
        $upd->close();
      }
      if ($ok) {
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        header('Location: admin.php');
        exit;
      } else {
        $error = '密码错误';
      }
    }
  }
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>管理员登录 - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 520px;">
  <div class="card shadow-sm">
    <div class="card-body">
      <h3 class="card-title mb-4">管理员登录</h3>
      <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
      <form method="post" action="admin_login.php">
        <div class="mb-3">
          <label class="form-label">用户名</label>
          <input type="text" name="username" class="form-control" required>
        </div>
        <div class="mb-3">
          <label class="form-label">密码</label>
          <input type="password" name="password" class="form-control" required>
        </div>
        <div class="d-grid">
          <button class="btn btn-primary" type="submit">登录后台</button>
        </div>
      </form>
      <div class="mt-3 text-end">
        <a class="text-muted" href="login.php">返回前台登录</a>
      </div>
    </div>
  </div>
</div>
</body>
</html>
<?php close_db_connection($conn); ?>
