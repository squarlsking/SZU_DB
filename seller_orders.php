<?php
/**
 * 卖家订单管理：仅显示当前卖家的子订单，支持发货（paid -> shipped），填写运单号
 */
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/navbar.php';
$conn = get_db_connection();

// 确保子单表存在
$conn->query("CREATE TABLE IF NOT EXISTS order_sellers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  order_id BIGINT UNSIGNED NOT NULL,
  seller_id BIGINT UNSIGNED NOT NULL,
  status ENUM('pending','paid','shipped','delivered','cancelled','completed') NOT NULL DEFAULT 'pending',
  tracking_no VARCHAR(100) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_os_order FOREIGN KEY(order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_os_seller FOREIGN KEY(seller_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='按卖家拆分的子订单';");

if (empty($_SESSION['role']) || $_SESSION['role'] !== 'seller') {
    die('无权限访问：仅卖家可查看');
}
$sellerId = (int)$_SESSION['user_id'];

// 发货动作（针对子单）
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ship') {
  $subId = (int)($_POST['sub_id'] ?? 0);
  $tracking = trim($_POST['tracking'] ?? '');
  if ($subId > 0) {
    $stmtC = $conn->prepare("SELECT os.order_id FROM order_sellers os WHERE os.id=? AND os.seller_id=? AND os.status='paid'");
    $stmtC->bind_param('ii', $subId, $sellerId);
    $stmtC->execute();
    $rowC = $stmtC->get_result()->fetch_assoc();
    $stmtC->close();
    if ($rowC) {
      $orderId = (int)$rowC['order_id'];
      $stmtU = $conn->prepare("UPDATE order_sellers SET status='shipped', tracking_no=?, updated_at=NOW() WHERE id=? AND status='paid'");
      $stmtU->bind_param('si', $tracking, $subId);
      $stmtU->execute();
      $stmtU->close();
      // 若该订单所有子单均已发货，则更新主单状态
      $resAll = $conn->query("SELECT COUNT(*) AS c FROM order_sellers WHERE order_id={$orderId} AND status NOT IN ('shipped','delivered','completed')");
      $rowAll = $resAll ? $resAll->fetch_assoc() : ['c' => 1];
      if ((int)$rowAll['c'] === 0) {
        $conn->query("UPDATE orders SET status='shipped', updated_at=NOW() WHERE id={$orderId} AND status IN ('paid','shipped')");
      }
    }
  }
  header('Location: seller_orders.php');
  exit;
}

// 查询卖家相关子订单
$sql = "SELECT os.id AS sub_id, os.order_id, os.status AS seller_status, os.tracking_no,
         o.total_amount, o.status AS order_status, o.created_at, u.username AS buyer_name
    FROM order_sellers os
    JOIN orders o ON os.order_id = o.id
    JOIN users u ON o.buyer_id = u.id
    WHERE os.seller_id = ?
    ORDER BY o.created_at DESC";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $sellerId);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>卖家订单 - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php render_navbar(''); ?>

<div class="container py-4">
  <h3 class="mb-3">卖家订单</h3>
  <div class="card">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-striped align-middle">
          <thead>
            <tr>
              <th>子单号</th>
              <th>主订单</th>
              <th>买家</th>
              <th>金额</th>
              <th>卖家状态</th>
              <th>主单状态</th>
              <th>下单时间</th>
              <th class="text-center">操作</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($orders)): ?>
              <tr><td colspan="8" class="text-center text-muted">暂无订单</td></tr>
            <?php else: ?>
              <?php foreach ($orders as $o): ?>
                <tr>
                  <td>#<?php echo (int)$o['sub_id']; ?></td>
                  <td>#<?php echo (int)$o['order_id']; ?></td>
                  <td><?php echo htmlspecialchars($o['buyer_name']); ?></td>
                  <td>¥<?php echo number_format((float)$o['total_amount'], 2); ?></td>
                  <td><?php echo htmlspecialchars($o['seller_status']); ?><?php if ($o['tracking_no']): ?><br><small class="text-muted">运单：<?php echo htmlspecialchars($o['tracking_no']); ?></small><?php endif; ?></td>
                  <td><?php echo htmlspecialchars($o['order_status']); ?></td>
                  <td><?php echo htmlspecialchars($o['created_at']); ?></td>
                  <td class="text-center">
                    <?php if ($o['seller_status'] === 'paid'): ?>
                      <form method="post" action="seller_orders.php" class="d-flex flex-column gap-2 align-items-center">
                        <input type="hidden" name="action" value="ship">
                        <input type="hidden" name="sub_id" value="<?php echo (int)$o['sub_id']; ?>">
                        <input type="text" name="tracking" class="form-control form-control-sm" placeholder="运单号" value="<?php echo htmlspecialchars($o['tracking_no']); ?>">
                        <button class="btn btn-sm btn-primary" type="submit">发货</button>
                      </form>
                    <?php else: ?>
                      <span class="text-muted">-</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<footer class="border-top py-4 mt-4">
  <div class="container text-center text-muted">© <?php echo date('Y'); ?> MarketProject</div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php close_db_connection($conn); ?>
