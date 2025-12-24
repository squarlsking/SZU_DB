<?php
/**
 * 卖家后台：管理自己的商品（新增、编辑、删除、图片上传）
 */
session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/navbar.php';
$conn = get_db_connection();

if (empty($_SESSION['role']) || $_SESSION['role'] !== 'seller') {
    die('无权限访问：卖家账号才能查看此页面');
}
$userId = (int)($_SESSION['user_id'] ?? 0);

// 如果 products 表没有 image_url 字段，则动态添加
if ($r = $conn->query("SHOW COLUMNS FROM products LIKE 'image_url'")) {
    if ($r->num_rows === 0) {
        $conn->query("ALTER TABLE products ADD COLUMN image_url VARCHAR(255) NULL COMMENT '商品图片URL'");
    }
    $r->close();
}

// 获取类别供选择
$categories = [];
if ($res = $conn->query("SELECT id, name FROM categories ORDER BY name")) {
    while ($row = $res->fetch_assoc()) $categories[] = $row;
    $res->close();
}

$err = '';
$ok = '';
$action = $_POST['action'] ?? '';

// 新增/编辑商品
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $price = (float)($_POST['price'] ?? 0);
    $stock = (int)($_POST['stock'] ?? 0);
    $category_id = (int)($_POST['category_id'] ?? 0);
    $description = trim($_POST['description'] ?? '');
    $image_url = null;

    // 处理图片上传（可选）
    if (!empty($_FILES['image']['name'])) {
        $uploadDir = __DIR__ . '/assets/uploads/';
        $basename = time() . '_' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $_FILES['image']['name']);
        $target = $uploadDir . $basename;
        if (move_uploaded_file($_FILES['image']['tmp_name'], $target)) {
            $image_url = 'assets/uploads/' . $basename; // 相对路径
        } else {
            $err = '图片上传失败';
        }
    }

    if ($err === '') {
        if ($action === 'create') {
            $stmt = $conn->prepare("INSERT INTO products (name, description, price, stock, status, seller_id, category_id, image_url, created_at) VALUES (?,?,?,?, 'active', ?, ?, ?, NOW())");
            $stmt->bind_param('ssdiiss', $name, $description, $price, $stock, $userId, $category_id, $image_url);
            if ($stmt->execute()) $ok = '商品创建成功'; else $err = '创建失败：' . $stmt->error;
            $stmt->close();
        } elseif ($action === 'update') {
            $pid = (int)($_POST['product_id'] ?? 0);
            if ($image_url) {
                $stmt = $conn->prepare("UPDATE products SET name=?, description=?, price=?, stock=?, category_id=?, image_url=?, updated_at=NOW() WHERE id=? AND seller_id=?");
                $stmt->bind_param('ssdiisii', $name, $description, $price, $stock, $category_id, $image_url, $pid, $userId);
            } else {
                $stmt = $conn->prepare("UPDATE products SET name=?, description=?, price=?, stock=?, category_id=?, updated_at=NOW() WHERE id=? AND seller_id=?");
                $stmt->bind_param('ssdiisii', $name, $description, $price, $stock, $category_id, $pid, $userId);
            }
            if ($stmt->execute()) $ok = '商品更新成功'; else $err = '更新失败：' . $stmt->error;
            $stmt->close();
        } elseif ($action === 'delete') {
            $pid = (int)($_POST['product_id'] ?? 0);
            $stmt = $conn->prepare("DELETE FROM products WHERE id=? AND seller_id=?");
            $stmt->bind_param('ii', $pid, $userId);
            if ($stmt->execute()) $ok = '商品已删除'; else $err = '删除失败：' . $stmt->error;
            $stmt->close();
        }
    }
    header('Location: seller.php');
    exit;
}

// 读取当前卖家的商品列表
$products = [];
$stmtL = $conn->prepare("SELECT p.id, p.name, p.price, p.stock, p.status, p.image_url, c.name AS category_name FROM products p JOIN categories c ON p.category_id = c.id WHERE p.seller_id = ? ORDER BY p.updated_at DESC");
$stmtL->bind_param('i', $userId);
$stmtL->execute();
$resL = $stmtL->get_result();
if ($resL) $products = $resL->fetch_all(MYSQLI_ASSOC);
$stmtL->close();
?>
<!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>卖家后台 - MarketProject</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<?php render_navbar(''); ?>

<div class="container py-4">
  <h3 class="mb-3">卖家后台</h3>

  <div class="card mb-4">
    <div class="card-body">
      <h5 class="card-title">新增商品</h5>
      <form method="post" action="seller.php" enctype="multipart/form-data">
        <input type="hidden" name="action" value="create">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">商品名称</label>
            <input type="text" name="name" class="form-control" required>
          </div>
          <div class="col-md-3">
            <label class="form-label">价格</label>
            <input type="number" step="0.01" name="price" class="form-control" required>
          </div>
          <div class="col-md-3">
            <label class="form-label">库存</label>
            <input type="number" name="stock" class="form-control" required>
          </div>
          <div class="col-md-6">
            <label class="form-label">类别</label>
            <select name="category_id" class="form-select" required>
              <?php foreach ($categories as $c): ?>
                <option value="<?php echo (int)$c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label">商品图片</label>
            <input type="file" name="image" class="form-control" accept="image/*">
          </div>
          <div class="col-12">
            <label class="form-label">描述</label>
            <textarea name="description" class="form-control" rows="3"></textarea>
          </div>
        </div>
        <div class="mt-3">
          <button class="btn btn-primary" type="submit">发布商品</button>
        </div>
      </form>
    </div>
  </div>

  <div class="card">
    <div class="card-body">
      <h5 class="card-title">商品列表</h5>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>图片</th>
              <th>名称</th>
              <th>类别</th>
              <th class="text-end">价格</th>
              <th class="text-end">库存</th>
              <th class="text-center">操作</th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($products as $p): ?>
            <tr>
              <td>
                <?php $img = $p['image_url'] ? $p['image_url'] : ('https://picsum.photos/seed/' . (int)$p['id'] . '/80/60'); ?>
                <img src="<?php echo htmlspecialchars($img); ?>" class="rounded" alt="图" style="width:80px;height:60px;object-fit:cover;">
              </td>
              <td><?php echo htmlspecialchars($p['name']); ?></td>
              <td><?php echo htmlspecialchars($p['category_name']); ?></td>
              <td class="text-end">¥<?php echo number_format((float)$p['price'], 2); ?></td>
              <td class="text-end"><?php echo (int)$p['stock']; ?></td>
              <td class="text-center">
                <!-- 编辑表单 -->
                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#edit-<?php echo (int)$p['id']; ?>">编辑</button>
                <form method="post" action="seller.php" class="d-inline" onsubmit="return confirm('确认删除该商品？');">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
                  <button class="btn btn-sm btn-outline-danger" type="submit">删除</button>
                </form>
              </td>
            </tr>
            <tr class="collapse" id="edit-<?php echo (int)$p['id']; ?>">
              <td colspan="6">
                <form method="post" action="seller.php" enctype="multipart/form-data">
                  <input type="hidden" name="action" value="update">
                  <input type="hidden" name="product_id" value="<?php echo (int)$p['id']; ?>">
                  <div class="row g-3">
                    <div class="col-md-6">
                      <label class="form-label">商品名称</label>
                      <input type="text" name="name" class="form-control" value="<?php echo htmlspecialchars($p['name']); ?>" required>
                    </div>
                    <div class="col-md-3">
                      <label class="form-label">价格</label>
                      <input type="number" step="0.01" name="price" class="form-control" value="<?php echo (float)$p['price']; ?>" required>
                    </div>
                    <div class="col-md-3">
                      <label class="form-label">库存</label>
                      <input type="number" name="stock" class="form-control" value="<?php echo (int)$p['stock']; ?>" required>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label">类别</label>
                      <select name="category_id" class="form-select" required>
                        <?php foreach ($categories as $c): ?>
                          <option value="<?php echo (int)$c['id']; ?>" <?php echo ($c['name'] === $p['category_name'] ? 'selected' : ''); ?>><?php echo htmlspecialchars($c['name']); ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>
                    <div class="col-md-6">
                      <label class="form-label">替换图片</label>
                      <input type="file" name="image" class="form-control" accept="image/*">
                    </div>
                    <div class="col-12">
                      <label class="form-label">描述</label>
                      <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                  </div>
                  <div class="mt-3">
                    <button class="btn btn-primary" type="submit">保存修改</button>
                  </div>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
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
