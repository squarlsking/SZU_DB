<?php
/**
 * 每周排行榜：根据最近7天订单详情统计，展示热销商品与卖家榜单
 */
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/navbar.php';
$conn = get_db_connection();

$mode = $_GET['mode'] ?? 'product'; // product | seller

$start = date('Y-m-d 00:00:00', strtotime('-7 days'));
$end = date('Y-m-d 23:59:59');

if ($mode === 'seller') {
    $sql = "SELECT u.id AS seller_id, u.username AS seller_name,
                   SUM(od.quantity) AS total_qty,
                   SUM(od.quantity * od.unit_price) AS total_revenue
            FROM order_details od
            JOIN orders o ON od.order_id = o.id
            JOIN users u ON od.seller_id = u.id
            WHERE o.created_at BETWEEN ? AND ?
            GROUP BY u.id, u.username
            ORDER BY total_revenue DESC
            LIMIT 10";
} else {
    // product ranking
    $sql = "SELECT p.id AS product_id, p.name AS product_name,
                   SUM(od.quantity) AS total_qty,
                   SUM(od.quantity * od.unit_price) AS total_revenue
            FROM order_details od
            JOIN orders o ON od.order_id = o.id
            JOIN products p ON od.product_id = p.id
            WHERE o.created_at BETWEEN ? AND ?
            GROUP BY p.id, p.name
            ORDER BY total_qty DESC
            LIMIT 10";
}
$stmt = $conn->prepare($sql);
$stmt->bind_param('ss', $start, $end);
$stmt->execute();
$res = $stmt->get_result();
$rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
$stmt->close();
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>每周排行榜 - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php render_navbar(''); ?>

<div class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3>每周排行榜（最近7天）</h3>
    <div>
      <a class="btn btn-outline-primary me-2" href="leaderboard.php?mode=product">商品榜</a>
      <a class="btn btn-outline-primary" href="leaderboard.php?mode=seller">卖家榜</a>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-striped align-middle">
          <thead>
            <tr>
              <th>#</th>
              <?php if ($mode === 'seller'): ?>
                <th>卖家</th>
              <?php else: ?>
                <th>商品</th>
              <?php endif; ?>
              <th class="text-end">销量</th>
              <th class="text-end">销售额</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($rows)): ?>
              <tr><td colspan="4" class="text-center text-muted">暂无数据</td></tr>
            <?php else: ?>
              <?php foreach ($rows as $i => $r): ?>
                <tr>
                  <td><?php echo $i + 1; ?></td>
                  <td>
                    <?php if ($mode === 'seller'): ?>
                      <?php echo htmlspecialchars($r['seller_name']); ?>
                    <?php else: ?>
                      <a href="product.php?id=<?php echo (int)$r['product_id']; ?>" class="text-decoration-none">
                        <?php echo htmlspecialchars($r['product_name']); ?>
                      </a>
                    <?php endif; ?>
                  </td>
                  <td class="text-end"><?php echo (int)$r['total_qty']; ?></td>
                  <td class="text-end text-danger">¥<?php echo number_format((float)$r['total_revenue'], 2); ?></td>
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
