<?php
/**
 * 管理员后台：创建卖家账号 + 监控数据
 */
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/navbar.php';
$conn = get_db_connection();

// 确保用户表有完整的字段结构
$checkCol = $conn->query("SHOW COLUMNS FROM users LIKE 'account_status'");
if ($checkCol && $checkCol->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN account_status ENUM('active','frozen') NOT NULL DEFAULT 'active' COMMENT '账户状态' AFTER role");
}
if ($checkCol) $checkCol->close();

// 验证表结构（调试用）
$userCols = [];
if ($resCols = $conn->query("SHOW COLUMNS FROM users")) {
  while ($c = $resCols->fetch_assoc()) { $userCols[$c['Field']] = $c; }
  $resCols->close();
}

// 创建违规记录表
$conn->query("CREATE TABLE IF NOT EXISTS violation_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NULL,
  reason TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_vl_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='违规记录';");

// 兼容旧表：补齐 reason 字段
$vlCols = [];
if ($resVl = $conn->query("SHOW COLUMNS FROM violation_logs")) {
  while ($c = $resVl->fetch_assoc()) { $vlCols[$c['Field']] = true; }
  $resVl->close();
}
if (!isset($vlCols['reason'])) {
  $conn->query("ALTER TABLE violation_logs ADD COLUMN reason TEXT NOT NULL AFTER product_id");
}

// 先处理创建卖家（不重定向）
$err = '';
$ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_seller') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $email = trim($_POST['email'] ?? '');
    
    if ($username === '' || $password === '') {
        $err = '请填写用户名与密码';
    } else {
        // 检查用户名是否已存在
        $stmt = $conn->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        if (!$stmt) {
            $err = '数据库错误（检查用户名）：' . $conn->error;
        } else {
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $res = $stmt->get_result();
            $exists = $res && $res->num_rows > 0;
            $stmt->close();
            
            if ($exists) {
                $err = '该用户名已存在';
            } else {
                // 尝试用 account_status 字段创建（新表结构）
                $role = 'seller';
                $status = 'active';
                $accountStatus = 'active';
                $hash = password_hash($password, PASSWORD_DEFAULT);
                
                $stmt2 = $conn->prepare('INSERT INTO users (username, password_hash, email, role, status, account_status, created_at) VALUES (?,?,?,?,?,?,NOW())');
                
                if (!$stmt2) {
                  // 如果 account_status 不存在或有其他问题，降级为不含该字段的 INSERT
                  $stmt2 = $conn->prepare('INSERT INTO users (username, password_hash, email, role, status, created_at) VALUES (?,?,?,?,?,NOW())');
                  if ($stmt2) {
                    $stmt2->bind_param('sssss', $username, $hash, $email, $role, $status);
                    if ($stmt2->execute()) {
                      $ok = '卖家账号创建成功';
                    } else {
                      $err = '创建失败：' . $stmt2->error;
                    }
                    $stmt2->close();
                  } else {
                    $err = '数据库错误（INSERT 降级失败）：' . $conn->error;
                  }
                } else {
                  $stmt2->bind_param('ssssss', $username, $hash, $email, $role, $status, $accountStatus);
                  if ($stmt2->execute()) {
                    $ok = '卖家账号创建成功';
                  } else {
                    $err = '创建失败：' . $stmt2->error;
                  }
                  $stmt2->close();
                }
            }
        }
    }
    // 创建卖家不重定向，继续展示表单和消息
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
  // 其他所有操作都在这里，处理后重定向
  $action = $_POST['action'] ?? '';

    
  if ($action === 'freeze_user') {
    $userId = (int)($_POST['user_id'] ?? 0);
    $reason = trim($_POST['reason'] ?? '');
    if ($userId > 0) {
      $conn->query("UPDATE users SET account_status='frozen' WHERE id={$userId}");
      if (!empty($reason)) {
        $stmt = $conn->prepare("INSERT INTO violation_logs (user_id, reason) VALUES (?,?)");
        if ($stmt) {
          $stmt->bind_param('is', $userId, $reason);
          $stmt->execute();
          $stmt->close();
        } else {
          // prepare 失败时直接执行一次安全转义的 SQL，避免中断
          $uid = (int)$userId;
          $escReason = $conn->real_escape_string($reason);
          $conn->query("INSERT INTO violation_logs (user_id, reason) VALUES ({$uid}, '{$escReason}')");
        }
      }
    }
  } elseif ($action === 'unfreeze_user') {
    $userId = (int)($_POST['user_id'] ?? 0);
    if ($userId > 0) {
      $conn->query("UPDATE users SET account_status='active' WHERE id={$userId}");
    }
  } elseif ($action === 'delete_seller') {
    $sellerId = (int)($_POST['user_id'] ?? 0);
    if ($sellerId > 0) {
      $conn->begin_transaction();
      try {
        // 1. 收集该卖家相关的所有订单ID（作为卖家的订单）
        $sellerOrderIds = [];
        $resO = $conn->query("SELECT DISTINCT order_id FROM order_details WHERE seller_id={$sellerId}");
        if ($resO) {
          while ($r = $resO->fetch_assoc()) { $sellerOrderIds[] = (int)$r['order_id']; }
          $resO->close();
        }

        // 2. 收集该用户作为买家的所有订单ID
        $buyerOrderIds = [];
        $resB = $conn->query("SELECT id FROM orders WHERE buyer_id={$sellerId}");
        if ($resB) {
          while ($r = $resB->fetch_assoc()) { $buyerOrderIds[] = (int)$r['id']; }
          $resB->close();
        }

        // 合并所有相关订单ID
        $allOrderIds = array_unique(array_merge($sellerOrderIds, $buyerOrderIds));
        $orderList = empty($allOrderIds) ? '' : implode(',', $allOrderIds);

        // 3. 删除投诉（所有与该用户相关的）
        $whereComplaints = "against_user_id={$sellerId} OR complainer_id={$sellerId}";
        if ($orderList !== '') {
          $whereComplaints .= " OR order_id IN ({$orderList})";
        }
        if (!$conn->query("DELETE FROM complaints WHERE {$whereComplaints}")) throw new Exception($conn->error);

        // 4. 删除违规记录
        if (!$conn->query("DELETE FROM violation_logs WHERE user_id={$sellerId}")) throw new Exception($conn->error);

        // 5. 删除收藏（用户的收藏 + 该卖家商品的收藏）
        if (!$conn->query("DELETE FROM favorites WHERE user_id={$sellerId}")) throw new Exception($conn->error);
        $sqlFav = "DELETE f FROM favorites f JOIN products p ON f.product_id = p.id WHERE p.seller_id={$sellerId}";
        if (!$conn->query($sqlFav)) throw new Exception($conn->error);

        // 6. 删除购物车记录
        if (!$conn->query("DELETE FROM carts WHERE buyer_id={$sellerId}")) throw new Exception($conn->error);

        // 7. 删除浏览记录
        if (!$conn->query("DELETE FROM product_views WHERE user_id={$sellerId}")) throw new Exception($conn->error);

        // 8. 删除订单相关数据
        if ($orderList !== '') {
          if (!$conn->query("DELETE FROM order_sellers WHERE order_id IN ({$orderList})")) throw new Exception($conn->error);
          if (!$conn->query("DELETE FROM order_details WHERE order_id IN ({$orderList})")) throw new Exception($conn->error);
          if (!$conn->query("DELETE FROM orders WHERE id IN ({$orderList})")) throw new Exception($conn->error);
        }

        // 9. 删除该卖家的商品
        if (!$conn->query("DELETE FROM products WHERE seller_id={$sellerId}")) throw new Exception($conn->error);

        // 10. 最后删除用户账号
        if (!$conn->query("DELETE FROM users WHERE id={$sellerId}")) throw new Exception($conn->error);

        $conn->commit();
        $ok = '用户及其所有相关数据已删除';
      } catch (Exception $e) {
        $conn->rollback();
        $err = '删除失败：' . $e->getMessage();
      }
    }
  } elseif ($action === 'sync_categories') {
    $cats = [
      '春茶新芽','时令水果','地方小吃','山货干货','特色饮品','节庆礼盒','滋补养生'
    ];
    $conn->begin_transaction();
    try {
      // 合并重复类别：保留最小 id，产品指向保留的类别
      $dupRes = $conn->query("SELECT name, MIN(id) AS keep_id, GROUP_CONCAT(id) AS ids, COUNT(*) AS cnt FROM categories GROUP BY name HAVING cnt > 1");
      if ($dupRes) {
        while ($row = $dupRes->fetch_assoc()) {
          $keepId = (int)$row['keep_id'];
          $ids = array_map('intval', explode(',', $row['ids']));
          $removeIds = array_diff($ids, [$keepId]);
          if (!empty($removeIds)) {
            $idList = implode(',', $removeIds);
            if (!$conn->query("UPDATE products SET category_id={$keepId} WHERE category_id IN ({$idList})")) throw new Exception($conn->error);
            if (!$conn->query("DELETE FROM categories WHERE id IN ({$idList})")) throw new Exception($conn->error);
          }
        }
        $dupRes->close();
      }

      // 确保唯一索引阻止将来重复
      $idx = $conn->query("SHOW INDEX FROM categories WHERE Key_name='uniq_categories_name'");
      if ($idx && $idx->num_rows === 0) {
        if (!$conn->query("ALTER TABLE categories ADD UNIQUE KEY uniq_categories_name(name)")) throw new Exception($conn->error);
      }
      if ($idx) $idx->close();

      foreach ($cats as $c) {
        $stmt = $conn->prepare("INSERT IGNORE INTO categories (name) VALUES (?)");
        $stmt->bind_param('s', $c);
        $stmt->execute();
        $stmt->close();
      }

      $conn->commit();
      $ok = '已同步特色时令分类，并合并重复类别';
    } catch (Exception $e) {
      $conn->rollback();
      $err = '同步失败：' . $e->getMessage();
    }
  } elseif ($action === 'clear_all_users') {
    // 清空所有非admin用户 - 需要确认文本
    $confirmText = trim($_POST['confirm_text'] ?? '');
    if ($confirmText !== 'confirm') {
      $err = '确认文本不正确，请输入 confirm';
    } else {
      $conn->begin_transaction();
      try {
      // 获取所有非admin用户的ID
      $allUsers = $conn->query("SELECT id FROM users WHERE role != 'admin'");
      $userIds = [];
      if ($allUsers) {
        while ($row = $allUsers->fetch_assoc()) {
          $userIds[] = (int)$row['id'];
        }
        $allUsers->close();
      }

      if (!empty($userIds)) {
        $idList = implode(',', $userIds);

        // 删除收藏
        if (!$conn->query("DELETE FROM favorites WHERE user_id IN ({$idList})")) throw new Exception($conn->error);

        // 删除投诉
        if (!$conn->query("DELETE FROM complaints WHERE complainer_id IN ({$idList}) OR against_user_id IN ({$idList})")) throw new Exception($conn->error);

        // 删除违规记录
        if (!$conn->query("DELETE FROM violation_logs WHERE user_id IN ({$idList})")) throw new Exception($conn->error);

        // 获取这些用户的订单ID
        $orderRes = $conn->query("SELECT DISTINCT id FROM orders WHERE buyer_id IN ({$idList})");
        $orderIds = [];
        if ($orderRes) {
          while ($row = $orderRes->fetch_assoc()) {
            $orderIds[] = (int)$row['id'];
          }
          $orderRes->close();
        }

        // 删除订单相关数据
        if (!empty($orderIds)) {
          $orderList = implode(',', $orderIds);
          if (!$conn->query("DELETE FROM order_sellers WHERE order_id IN ({$orderList})")) throw new Exception($conn->error);
          if (!$conn->query("DELETE FROM order_details WHERE order_id IN ({$orderList})")) throw new Exception($conn->error);
          if (!$conn->query("DELETE FROM orders WHERE id IN ({$orderList})")) throw new Exception($conn->error);
        }

        // 删除这些用户作为卖家的商品和相关数据
        $productRes = $conn->query("SELECT DISTINCT order_id FROM order_details WHERE seller_id IN ({$idList})");
        $sellerOrderIds = [];
        if ($productRes) {
          while ($row = $productRes->fetch_assoc()) {
            $sellerOrderIds[] = (int)$row['order_id'];
          }
          $productRes->close();
        }

        if (!empty($sellerOrderIds)) {
          $sellerOrderList = implode(',', $sellerOrderIds);
          if (!$conn->query("DELETE FROM order_sellers WHERE order_id IN ({$sellerOrderList})")) throw new Exception($conn->error);
          if (!$conn->query("DELETE FROM order_details WHERE order_id IN ({$sellerOrderList})")) throw new Exception($conn->error);
          if (!$conn->query("DELETE FROM orders WHERE id IN ({$sellerOrderList})")) throw new Exception($conn->error);
        }

        // 删除卖家的商品收藏
        $sqlFav = "DELETE f FROM favorites f JOIN products p ON f.product_id = p.id WHERE p.seller_id IN ({$idList})";
        if (!$conn->query($sqlFav)) throw new Exception($conn->error);

        // 删除卖家的商品
        if (!$conn->query("DELETE FROM products WHERE seller_id IN ({$idList})")) throw new Exception($conn->error);

        // 删除用户浏览记录
        if (!$conn->query("DELETE FROM product_views WHERE user_id IN ({$idList})")) throw new Exception($conn->error);

        // 最后删除用户
        if (!$conn->query("DELETE FROM users WHERE id IN ({$idList})")) throw new Exception($conn->error);
      }

      $conn->commit();
      $ok = '已清空所有非admin用户及其相关数据';
    } catch (Exception $e) {
      $conn->rollback();
      $err = '清空失败：' . $e->getMessage();
    }
    } // 关闭 if confirmText 条件
  }
  header('Location: admin.php');
  exit;
}

if (empty($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
  header('Location: admin_login.php');
  exit;
}

// 监控数据（统计）
$metrics = [
    '用户数' => 0,
    '卖家数' => 0,
    '商品数' => 0,
    '订单数' => 0,
    '投诉数' => 0,
    '违规记录数' => 0,
];

$queries = [
    '用户数' => "SELECT COUNT(*) AS c FROM users",
    '卖家数' => "SELECT COUNT(*) AS c FROM users WHERE role='seller'",
    '商品数' => "SELECT COUNT(*) AS c FROM products",
    '订单数' => "SELECT COUNT(*) AS c FROM orders",
    '投诉数' => "SELECT COUNT(*) AS c FROM complaints",
    '违规记录数' => "SELECT COUNT(*) AS c FROM violation_logs",
];
foreach ($queries as $k => $q) {
    if ($r = $conn->query($q)) {
        $row = $r->fetch_assoc();
        $metrics[$k] = (int)$row['c'];
        $r->close();
    }
}

// 【图表数据1】每个类别的商品数量统计（饼图）
$categoryData = [];
$resCat = $conn->query("SELECT c.name, COUNT(p.id) AS count FROM categories c LEFT JOIN products p ON c.id = p.category_id GROUP BY c.id, c.name ORDER BY c.name");
if ($resCat) {
    while ($row = $resCat->fetch_assoc()) {
        $categoryData[] = $row;
    }
    $resCat->close();
}

// 【图表数据2】各状态的订单数量统计（柱状图）
$orderStatusData = [];
$resStatus = $conn->query("SELECT status, COUNT(*) AS count FROM orders GROUP BY status ORDER BY status");
if ($resStatus) {
    while ($row = $resStatus->fetch_assoc()) {
        $orderStatusData[] = $row;
    }
    $resStatus->close();
}

// 为JavaScript准备JSON数据
$chartDataJson = json_encode([
    'categories' => $categoryData,
    'orderStatus' => $orderStatusData
]);


?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>管理员后台 - 特色时令商店</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
</head>
<body>
<?php render_navbar(''); ?>

<div class="container py-4">
  <h3 class="mb-4">📊 管理员后台</h3>

  <!-- 数据可视化图表区 -->
  <div class="row g-4 mb-4">
    <div class="col-lg-6">
      <div class="card shadow-sm">
        <div class="card-header bg-primary text-white">
          <h5 class="mb-0">📦 商品类别分布</h5>
        </div>
        <div class="card-body p-3">
          <canvas id="categoryChart" style="max-height: 300px;"></canvas>
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card shadow-sm">
        <div class="card-header bg-success text-white">
          <h5 class="mb-0">📋 订单状态分布</h5>
        </div>
        <div class="card-body p-3">
          <canvas id="orderStatusChart" style="max-height: 300px;"></canvas>
        </div>
      </div>
    </div>
  </div>

  <!-- 分隔线 -->
  <hr class="mb-4">

  <div class="row g-4">
    <div class="col-lg-6">
      <div class="card">
        <div class="card-body">
          <h5 class="card-title">创建卖家账号</h5>
          <?php if ($err): ?><div class="alert alert-danger"><?php echo htmlspecialchars($err); ?></div><?php endif; ?>
          <?php if ($ok): ?><div class="alert alert-success"><?php echo htmlspecialchars($ok); ?></div><?php endif; ?>
          <form method="post" action="admin.php">
            <input type="hidden" name="action" value="create_seller">
            <div class="mb-3">
              <label class="form-label">用户名</label>
              <input type="text" name="username" class="form-control" required>
            </div>
            <div class="mb-3">
              <label class="form-label">密码</label>
              <input type="password" name="password" class="form-control" required>
            </div>
            <div class="mb-3">
              <label class="form-label">邮箱</label>
              <input type="email" name="email" class="form-control">
            </div>
            <div class="d-grid">
              <button class="btn btn-primary" type="submit">创建卖家</button>
            </div>
          </form>
        </div>
      </div>
    </div>
    <div class="col-lg-6">
      <div class="card">
        <div class="card-body">
          <h5 class="card-title">系统监控数据</h5>
          <ul class="list-group list-group-flush">
            <?php foreach ($metrics as $k => $v): ?>
              <li class="list-group-item d-flex justify-content-between align-items-center">
                <?php echo htmlspecialchars($k); ?>
                <span class="badge bg-primary rounded-pill"><?php echo (int)$v; ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
  </div>

  <div class="mt-4">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">用户管理</h5>
        <div class="table-responsive">
          <table class="table table-striped align-middle">
            <thead>
              <tr>
                <th>ID</th>
                <th>用户名</th>
                <th>角色</th>
                <th>账户状态</th>
                <th>违规次数</th>
                <th>操作</th>
              </tr>
            </thead>
            <tbody>
              <?php
                $sqlUsers = "SELECT u.id, u.username, u.role, u.account_status, 
                             (SELECT COUNT(*) FROM violation_logs WHERE user_id = u.id) AS violations
                             FROM users u WHERE u.role IN ('buyer','seller') ORDER BY u.id DESC";
                $users = $conn->query($sqlUsers)->fetch_all(MYSQLI_ASSOC);
                foreach ($users as $user):
              ?>
                <tr>
                  <td><?php echo (int)$user['id']; ?></td>
                  <td><?php echo htmlspecialchars($user['username']); ?></td>
                  <td><?php echo htmlspecialchars($user['role']); ?></td>
                  <td>
                    <span class="badge <?php echo $user['account_status'] === 'frozen' ? 'bg-danger' : 'bg-success'; ?>">
                      <?php echo $user['account_status'] === 'frozen' ? '已冻结' : '正常'; ?>
                    </span>
                  </td>
                  <td><?php echo (int)$user['violations']; ?></td>
                  <td>
                    <?php if ($user['account_status'] === 'active'): ?>
                      <button class="btn btn-sm btn-warning" data-bs-toggle="modal" data-bs-target="#freezeModal<?php echo $user['id']; ?>">冻结</button>
                      <div class="modal fade" id="freezeModal<?php echo $user['id']; ?>" tabindex="-1">
                        <div class="modal-dialog">
                          <div class="modal-content">
                            <form method="post" action="admin.php">
                              <input type="hidden" name="action" value="freeze_user">
                              <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                              <div class="modal-header">
                                <h5 class="modal-title">冻结账号 <?php echo htmlspecialchars($user['username']); ?></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                              </div>
                              <div class="modal-body">
                                <div class="mb-3">
                                  <label class="form-label">违规原因</label>
                                  <textarea name="reason" class="form-control" rows="3" required></textarea>
                                </div>
                              </div>
                              <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                                <button type="submit" class="btn btn-danger">确认冻结</button>
                              </div>
                            </form>
                          </div>
                        </div>
                      </div>
                    <?php else: ?>
                      <form method="post" action="admin.php" class="d-inline">
                        <input type="hidden" name="action" value="unfreeze_user">
                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                        <button class="btn btn-sm btn-success" type="submit">解冻</button>
                      </form>
                    <?php endif; ?>
                    <?php if ($user['role'] === 'seller'): ?>
                      <form method="post" action="admin.php" class="d-inline" onsubmit="return confirm('删除卖家将清空其商品及相关订单，确定继续？');">
                        <input type="hidden" name="action" value="delete_seller">
                        <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                        <button class="btn btn-sm btn-outline-danger" type="submit">删除卖家</button>
                      </form>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="mt-4">
    <form method="post" action="admin.php" class="d-inline">
      <input type="hidden" name="action" value="sync_categories">
      <button class="btn btn-outline-success" type="submit">同步特色时令分类</button>
    </form>
    <a class="btn btn-outline-primary ms-2" href="leaderboard.php">查看每周排行榜</a>
    <a class="btn btn-outline-warning ms-2" href="complaints.php">投诉管理</a>
    <button class="btn btn-outline-danger ms-2" data-bs-toggle="modal" data-bs-target="#clearUsersModal">清空所有非admin用户</button>
  </div>

  <!-- 清空用户确认模态框 -->
  <div class="modal fade" id="clearUsersModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
      <div class="modal-content border-danger">
        <form method="post" action="admin.php" id="clearUsersForm">
          <input type="hidden" name="action" value="clear_all_users">
          <div class="modal-header bg-danger text-white">
            <h5 class="modal-title">⚠️ 清空所有非admin用户 - 此操作不可恢复！</h5>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
          </div>
          <div class="modal-body">
            <div class="alert alert-danger mb-3">
              <strong>🔴 危险操作警告：</strong><br>
              此操作将<strong>永久删除</strong>所有非admin用户及其所有相关数据：
              <ul class="mb-0 mt-2">
                <li>✗ 所有买家和卖家账号</li>
                <li>✗ 所有商品及商品图片</li>
                <li>✗ 所有订单记录</li>
                <li>✗ 所有收藏和投诉</li>
                <li>✗ 所有浏览记录</li>
                <li>✗ 所有违规记录</li>
              </ul>
              <strong class="mt-2 d-block text-danger">⚠️ 数据库中的数据将被完全删除，无法恢复！</strong>
            </div>
            
            <div class="alert alert-warning">
              <strong>请按照以下步骤确认删除：</strong>
              <ol class="mb-0 mt-2">
                <li class="mb-2">在下方输入 <code>我确定删除所有用户</code> 完整文本</li>
                <li>点击"确认删除"按钮</li>
              </ol>
            </div>

            <div class="mb-3">
              <label class="form-label">请输入以下文本以确认（区分大小写）：</label>
              <code class="bg-light p-2 d-block mb-2">我确定删除所有用户</code>
              <input type="text" name="confirm_text" class="form-control form-control-lg" placeholder="请输入上面的文本" autocomplete="off">
            </div>
          </div>
          <div class="modal-footer">
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
            <button type="submit" class="btn btn-danger btn-lg" id="confirmDeleteBtn" disabled>确认删除</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script>
  document.getElementById('clearUsersForm').addEventListener('input', function(e) {
    const input = this.querySelector('input[name=confirm_text]');
    const btn = document.getElementById('confirmDeleteBtn');
    btn.disabled = input.value !== '我确定删除所有用户';
  });

  document.getElementById('clearUsersForm').addEventListener('submit', function(e) {
    const input = this.querySelector('input[name=confirm_text]');
    if (input.value !== '我确定删除所有用户') {
      e.preventDefault();
      alert('请正确输入确认文本！');
      return false;
    }
    if (!confirm('这是最后一次警告！\n\n您真的要删除所有非admin用户吗？\n这个操作无法撤销！')) {
      e.preventDefault();
      return false;
    }
  });
  </script>

  <!-- 图表渲染脚本 -->
  <script>
  // 获取服务端传过来的数据
  const chartData = <?php echo $chartDataJson; ?>;

  // 清新配色方案
  const colors = {
    primary: '#4E7FD4',
    success: '#26C281',
    warning: '#F39C12',
    danger: '#E74C3C',
    info: '#3498DB',
    secondary: '#95A5A6',
    light: '#ECF0F1',
    dark: '#2C3E50'
  };

  const categoryColors = [
    '#FF6B6B', '#4ECDC4', '#45B7D1', '#FFA07A', '#98D8C8',
    '#F7DC6F', '#BB8FCE', '#85C1E2', '#F8B88B', '#79D8C9'
  ];

  // 【图表1】类别饼图
  if (chartData.categories && chartData.categories.length > 0) {
    const categoryCtx = document.getElementById('categoryChart');
    if (categoryCtx) {
      const labels = chartData.categories.map(d => d.name);
      const data = chartData.categories.map(d => d.count);
      
      new Chart(categoryCtx, {
        type: 'doughnut',
        data: {
          labels: labels,
          datasets: [{
            data: data,
            backgroundColor: categoryColors.slice(0, labels.length),
            borderColor: '#fff',
            borderWidth: 2
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: true,
          plugins: {
            legend: {
              position: 'bottom',
              labels: {
                font: { size: 12 },
                padding: 15,
                usePointStyle: true
              }
            }
          }
        }
      });
    }
  }

  // 【图表2】订单状态柱状图
  if (chartData.orderStatus && chartData.orderStatus.length > 0) {
    const statusCtx = document.getElementById('orderStatusChart');
    if (statusCtx) {
      const labels = chartData.orderStatus.map(d => d.status);
      const data = chartData.orderStatus.map(d => d.count);
      
      // 状态标签翻译
      const statusTranslate = {
        'pending': '待支付',
        'paid': '已支付',
        'shipped': '已发货',
        'completed': '已完成',
        'cancelled': '已取消',
        'delivered': '已收货'
      };
      
      const displayLabels = labels.map(label => statusTranslate[label] || label);
      
      // 为不同状态分配颜色
      const statusColorMap = {
        'pending': colors.warning,
        'paid': colors.info,
        'shipped': colors.primary,
        'completed': colors.success,
        'cancelled': colors.danger,
        'delivered': colors.secondary
      };
      
      const barColors = labels.map(label => statusColorMap[label] || colors.secondary);
      
      new Chart(statusCtx, {
        type: 'bar',
        data: {
          labels: displayLabels,
          datasets: [{
            label: '订单数量',
            data: data,
            backgroundColor: barColors,
            borderColor: barColors.map(c => c + 'CC'),
            borderWidth: 1,
            borderRadius: 5
          }]
        },
        options: {
          indexAxis: 'x',
          responsive: true,
          maintainAspectRatio: true,
          plugins: {
            legend: {
              display: false
            }
          },
          scales: {
            y: {
              beginAtZero: true,
              ticks: {
                stepSize: 1
              }
            }
          }
        }
      });
    }
  }
  </script>

<footer class="border-top py-4 mt-4">
  <div class="container text-center text-muted">© <?php echo date('Y'); ?> MarketProject</div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
