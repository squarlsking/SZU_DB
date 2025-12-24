<?php
/**
 * 投诉管理：用户对订单投诉，管理员处理
 */
session_start();
require_once __DIR__ . '/config/db.php';
$navPath = __DIR__ . '/includes/navbar.php';
if (file_exists($navPath)) require_once $navPath;
$conn = get_db_connection();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$uid = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? 'buyer';

// 创建投诉表（含被投诉人，可为空）
$conn->query("CREATE TABLE IF NOT EXISTS complaints (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  against_user_id BIGINT UNSIGNED NULL,
  category ENUM('质量问题','物流问题','服务问题','其他') NOT NULL,
  reason TEXT NOT NULL,
  status ENUM('pending','处理中','已解决','已关闭') NOT NULL DEFAULT 'pending',
  admin_reply TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_complaint_order FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_complaint_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_complaint_against FOREIGN KEY(against_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='订单投诉';");

// 兼容旧表：把 complainer_id/content 迁移为 user_id/reason，并补全缺失列
$colInfo = [];
if ($resCols = $conn->query("SHOW COLUMNS FROM complaints")) {
  while ($c = $resCols->fetch_assoc()) {
    $colInfo[$c['Field']] = true;
  }
  $resCols->close();
}

// complainer_id -> user_id（旧字段改名）
if (!isset($colInfo['user_id']) && isset($colInfo['complainer_id'])) {
  $conn->query("ALTER TABLE complaints CHANGE complainer_id user_id BIGINT UNSIGNED NOT NULL COMMENT '投诉人用户主键'");
  $colInfo['user_id'] = true;
}
// 如果两者都没有，则新增 user_id
if (!isset($colInfo['user_id'])) {
  $conn->query("ALTER TABLE complaints ADD COLUMN user_id BIGINT UNSIGNED NOT NULL AFTER order_id");
  $colInfo['user_id'] = true;
}

// 被投诉人列：允许为空，老表可能存在且非空约束
if (!isset($colInfo['against_user_id'])) {
  $conn->query("ALTER TABLE complaints ADD COLUMN against_user_id BIGINT UNSIGNED NULL AFTER user_id");
} else {
  $conn->query("ALTER TABLE complaints MODIFY COLUMN against_user_id BIGINT UNSIGNED NULL");
}

// 内容列迁移为 reason
if (!isset($colInfo['reason']) && isset($colInfo['content'])) {
  $conn->query("ALTER TABLE complaints CHANGE content reason TEXT NOT NULL COMMENT '投诉原因'");
  $colInfo['reason'] = true;
}
if (!isset($colInfo['reason'])) {
  $conn->query("ALTER TABLE complaints ADD COLUMN reason TEXT NOT NULL AFTER category");
  $colInfo['reason'] = true;
}

// 类别列
if (!isset($colInfo['category'])) {
  $conn->query("ALTER TABLE complaints ADD COLUMN category ENUM('质量问题','物流问题','服务问题','其他') NOT NULL DEFAULT '其他' AFTER user_id");
  $colInfo['category'] = true;
}

// 删除旧的subject字段（如果存在）
if (isset($colInfo['subject'])) {
  $conn->query("ALTER TABLE complaints DROP COLUMN subject");
}

// 管理员回复列
if (!isset($colInfo['admin_reply'])) {
  $conn->query("ALTER TABLE complaints ADD COLUMN admin_reply TEXT NULL AFTER status");
}

// updated_at 时间戳列
if (!isset($colInfo['updated_at'])) {
  $conn->query("ALTER TABLE complaints ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER admin_reply");
}

// 状态枚举标准化与数据迁移（兼容旧的英文枚举）
$resStatusCol = $conn->query("SHOW COLUMNS FROM complaints WHERE Field='status'");
if ($resStatusCol && ($statusCol = $resStatusCol->fetch_assoc())) {
  $type = strtolower($statusCol['Type'] ?? '');
  // 如果还是旧的英文枚举，则执行迁移：先扩充枚举 -> 数据更新 -> 收缩到中文枚举
  if (strpos($type, "'open'") !== false || strpos($type, "'processing'") !== false || strpos($type, "'resolved'") !== false || strpos($type, "'rejected'") !== false) {
    // 1) 扩充枚举，包含新旧所有值
    $conn->query("ALTER TABLE complaints MODIFY COLUMN status ENUM('open','processing','resolved','rejected','pending','处理中','已解决','已关闭') NOT NULL DEFAULT 'pending'");
    // 2) 迁移数据到新的中文/标准值
    $conn->query("UPDATE complaints SET status='pending' WHERE status='open'");
    $conn->query("UPDATE complaints SET status='处理中' WHERE status='processing'");
    $conn->query("UPDATE complaints SET status='已解决' WHERE status='resolved'");
    $conn->query("UPDATE complaints SET status='已关闭' WHERE status='rejected'");
  }
  // 3) 最终将枚举收敛为目标集合
  $conn->query("ALTER TABLE complaints MODIFY COLUMN status ENUM('pending','处理中','已解决','已关闭') NOT NULL DEFAULT 'pending'");
}
if ($resStatusCol) { $resStatusCol->close(); }

$error = '';
$success = '';

// 获取URL参数中的订单号（从订单页面跳转来时）
$prefilledOrderId = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;

// 提交投诉（买家）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role !== 'admin') {
    $action = $_POST['action'] ?? '';
    if ($action === 'submit') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $category = $_POST['category'] ?? '';
        $reason = trim($_POST['reason'] ?? '');
        
        if ($orderId <= 0 || empty($category) || empty($reason)) {
            $error = '请填写完整投诉信息';
        } else {
            // 验证订单归属
            $stmtChk = $conn->prepare("SELECT id FROM orders WHERE id=? AND buyer_id=?");
            if (!$stmtChk) die('准备校验订单失败：' . $conn->error);
            $stmtChk->bind_param('ii', $orderId, $uid);
            $stmtChk->execute();
            $exists = $stmtChk->get_result()->num_rows > 0;
            $stmtChk->close();
            
            if ($exists) {
              // 尝试定位被投诉的卖家（取该订单的首个卖家）
              $againstId = null;
              if ($resSeller = $conn->prepare("SELECT seller_id FROM order_details WHERE order_id=? LIMIT 1")) {
                $resSeller->bind_param('i', $orderId);
                $resSeller->execute();
                $sellerRow = $resSeller->get_result()->fetch_assoc();
                $againstId = $sellerRow ? (int)$sellerRow['seller_id'] : null;
                $resSeller->close();
              }

              $stmt = $conn->prepare("INSERT INTO complaints (order_id, user_id, against_user_id, category, reason) VALUES (?,?,?,?,?)");
              if (!$stmt) die('准备投诉插入失败：' . $conn->error);
              $stmt->bind_param('iiiss', $orderId, $uid, $againstId, $category, $reason);
              if ($stmt->execute()) {
                  $success = '投诉已提交';
              } else {
                  $error = '提交失败：' . $stmt->error;
              }
              $stmt->close();
            } else {
                $error = '订单不存在或无权投诉';
            }
        }
    }
}

// 处理投诉（管理员）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role === 'admin') {
    $action = $_POST['action'] ?? '';
    if ($action === 'handle') {
        $complaintId = (int)($_POST['complaint_id'] ?? 0);
        $newStatus = $_POST['status'] ?? '';
        $reply = trim($_POST['reply'] ?? '');
        // 防御性映射：兼容可能传入的英文旧值
        $mapOldToNew = [
          'open' => 'pending',
          'processing' => '处理中',
          'resolved' => '已解决',
          'rejected' => '已关闭',
        ];
        if (isset($mapOldToNew[$newStatus])) {
          $newStatus = $mapOldToNew[$newStatus];
        }
        // 白名单校验
        $allowed = ['pending','处理中','已解决','已关闭'];
        if (!in_array($newStatus, $allowed, true)) {
          $error = '非法的状态值';
          $newStatus = '';
        }
        
        if ($complaintId > 0 && !empty($newStatus)) {
          $stmt = $conn->prepare("UPDATE complaints SET status=?, admin_reply=?, updated_at=NOW() WHERE id=?");
          if (!$stmt) die('准备投诉更新失败：' . $conn->error);
          $stmt->bind_param('ssi', $newStatus, $reply, $complaintId);
          $stmt->execute();
          $stmt->close();
          $success = '处理完成';
        }
    }
}

// 查询投诉列表
if ($role === 'admin') {
    // 管理员查看所有投诉
    $sql = "SELECT c.id, c.order_id, c.category, c.reason, c.status, c.admin_reply, c.created_at, u.username
            FROM complaints c
            JOIN users u ON c.user_id = u.id
            ORDER BY c.created_at DESC";
    $res = $conn->query($sql);
    $complaints = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
    if ($res) $res->close();
} else {
    // 用户查看自己的投诉
    $stmt = $conn->prepare("SELECT c.id, c.order_id, c.category, c.reason, c.status, c.admin_reply, c.created_at
                FROM complaints c
                WHERE c.user_id = ?
                ORDER BY c.created_at DESC");
    if (!$stmt) die('准备投诉列表查询失败：' . $conn->error);
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $complaints = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?php echo $role === 'admin' ? '投诉管理' : '我的投诉'; ?> - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php render_navbar('my'); ?>

<div class="container py-4">
  <h3 class="mb-3"><?php echo $role === 'admin' ? '投诉管理' : '我的投诉'; ?></h3>
  <?php if ($error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
  <?php if ($success): ?><div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div><?php endif; ?>

  <?php if ($role !== 'admin'): ?>
    <!-- 买家：提交投诉表单 -->
    <div class="card mb-4">
      <div class="card-body">
        <h5 class="card-title">提交新投诉</h5>
        <form method="post" action="complaints.php">
          <input type="hidden" name="action" value="submit">
          <div class="mb-3">
            <label class="form-label">订单号</label>
            <input type="number" name="order_id" class="form-control" value="<?php echo $prefilledOrderId > 0 ? $prefilledOrderId : ''; ?>" required>
            <?php if ($prefilledOrderId > 0): ?>
              <small class="text-muted">已自动填入订单号</small>
            <?php endif; ?>
          </div>
          <div class="mb-3">
            <label class="form-label">投诉类别</label>
            <select name="category" class="form-select" required>
              <option value="">请选择</option>
              <option value="质量问题">质量问题</option>
              <option value="物流问题">物流问题</option>
              <option value="服务问题">服务问题</option>
              <option value="其他">其他</option>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label">投诉原因</label>
            <textarea name="reason" class="form-control" rows="3" required></textarea>
          </div>
          <button class="btn btn-primary" type="submit">提交投诉</button>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <!-- 投诉列表 -->
  <div class="card">
    <div class="card-body">
      <h5 class="card-title">投诉记录</h5>
      <div class="table-responsive">
        <table class="table table-striped align-middle">
          <thead>
            <tr>
              <th>投诉ID</th>
              <th>订单号</th>
              <?php if ($role === 'admin'): ?><th>用户</th><?php endif; ?>
              <th>类别</th>
              <th>原因</th>
              <th>状态</th>
              <th>处理意见</th>
              <th>时间</th>
              <?php if ($role === 'admin'): ?><th>操作</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($complaints)): ?>
              <tr><td colspan="<?php echo $role === 'admin' ? 9 : 7; ?>" class="text-center text-muted">暂无投诉</td></tr>
            <?php else: ?>
              <?php foreach ($complaints as $c): ?>
                <tr>
                  <td>#<?php echo (int)$c['id']; ?></td>
                  <td>#<?php echo (int)$c['order_id']; ?></td>
                  <?php if ($role === 'admin'): ?><td><?php echo htmlspecialchars($c['username']); ?></td><?php endif; ?>
                  <td><?php echo htmlspecialchars($c['category']); ?></td>
                  <td><?php echo htmlspecialchars($c['reason']); ?></td>
                  <td><span class="badge <?php echo $c['status'] === 'pending' ? 'bg-warning' : 'bg-success'; ?>"><?php echo htmlspecialchars($c['status']); ?></span></td>
                  <td><?php echo htmlspecialchars($c['admin_reply'] ?: '-'); ?></td>
                  <td><?php echo htmlspecialchars($c['created_at']); ?></td>
                  <?php if ($role === 'admin'): ?>
                    <td>
                      <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#modal<?php echo $c['id']; ?>">处理</button>
                      <!-- Modal -->
                      <div class="modal fade" id="modal<?php echo $c['id']; ?>" tabindex="-1">
                        <div class="modal-dialog">
                          <div class="modal-content">
                            <form method="post" action="complaints.php">
                              <input type="hidden" name="action" value="handle">
                              <input type="hidden" name="complaint_id" value="<?php echo $c['id']; ?>">
                              <div class="modal-header">
                                <h5 class="modal-title">处理投诉 #<?php echo $c['id']; ?></h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                              </div>
                              <div class="modal-body">
                                <div class="mb-3">
                                  <label class="form-label">状态</label>
                                  <select name="status" class="form-select" required>
                                    <option value="处理中">处理中</option>
                                    <option value="已解决">已解决</option>
                                    <option value="已关闭">已关闭</option>
                                  </select>
                                </div>
                                <div class="mb-3">
                                  <label class="form-label">处理意见</label>
                                  <textarea name="reply" class="form-control" rows="3"></textarea>
                                </div>
                              </div>
                              <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">取消</button>
                                <button type="submit" class="btn btn-primary">保存</button>
                              </div>
                            </form>
                          </div>
                        </div>
                      </div>
                    </td>
                  <?php endif; ?>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
