# 4 数据库与系统设计与实现报告

本文件面向实验报告要求，依次包含：

- 4.1 系统业务拆解与功能需求
- 4.2 数据库概念模型设计 (CDM)
- 4.3 逻辑模型转换与物理设计 (LDM & PDM)
- 4.4 数据库可执行对象设计（视图 / 索引 / 触发器 / 存储过程）
- 4.5 前后台交互与系统实现
- 4.6 系统运行结果展示与验证

---

**4.1 系统业务拆解与功能需求**

- 系统概述：特色时令商店（MarketProject），提供商品展示、加入购物车、下单结算、用户收藏、投诉与管理后台等功能。

- 主要业务领域（按子系统拆解）：
  - 用户管理：注册/登录/角色（普通用户、商家、管理员）、基本信息维护、身份验证（session）。
  - 商品管理：商品上架/下架、分类管理、商品图片、库存（可扩展为库存字段）、价格与描述。
  - 购物车与订单流程：会话/持久化购物车、创建订单、订单明细、支付占位（实验中为模拟）、订单状态流转（待付款/已付款/已发货/已完成/已取消）。
  - 推荐与统计：同类商品推荐、浏览记录、收藏、热销统计、管理员可视化（Chart.js）。
  - 投诉与纠纷：提交投诉、管理员处理、状态变更与记录。
  - 后台管理：商品审核/编辑、订单管理、用户与商家管理、数据统计视图。

- 功能需求（按用例）简述：
  - 浏览商品：按分类与关键词检索，查看商品详情与图片。
  - 推荐机制：详情页展示同类别最新/热销商品（最多4条）。
  - 加入购物车：支持调整数量、计算小计与总价。
  - 下单生成订单：保存订单与订单明细，更新库存（实验中可选）。
  - 收藏/取消收藏：记录用户收藏行为。
  - 投诉提交流程：用户可提交投诉，管理员查看并处理。
  - 报表与图表：管理员页面展示分类占比、订单状态分布。

---

**4.2 数据库概念模型设计 (CDM)**

- 核心实体（概念实体）及其主要属性：
  - User（用户）：user_id, username, password_hash, role, email, created_at
  - Product（商品）：product_id, name, description, price, image_url, category_id, status, created_at
  - Category（分类）：category_id, name, parent_id
  - Order（订单）：order_id, user_id, total_amount, status, created_at
  - OrderItem（订单明细）：order_item_id, order_id, product_id, quantity, unit_price
  - Cart（购物车 / 会话项）：session_id/user_id, product_id, quantity（实验中以 session 存储）
  - Favorite（收藏）：fav_id, user_id, product_id, created_at
  - Complaint（投诉）：complaint_id, user_id, order_id?, product_id?, content, status, created_at
  - ProductView（浏览记录）：view_id, user_id?, product_id, viewed_at
  - ViolationLog（违规/审计日志）：id, entity, message, level, created_at

- 关系（ER）要点：
  - `User 1 - N Order`
  - `Order 1 - N OrderItem`, `Product 1 - N OrderItem`
  - `Category 1 - N Product`
  - `User N - N Product`(通过 Favorite)
  - `Product` 可被 `ProductView` 多次记录

- 简要 ER 图（文字版）:
  - User --< Order --< OrderItem >-- Product --< Category
  - User --< Favorite >-- Product
  - Product --< ProductView

---

**4.3 逻辑模型转换与物理设计 (LDM & PDM)**

下面给出核心表的逻辑/物理结构示例（用于 MySQL / InnoDB）：

- `users` 表（示例）：

```sql
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('user','seller','admin') DEFAULT 'user',
  email VARCHAR(120),
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

- `categories` 表：

```sql
CREATE TABLE categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  parent_id INT NULL,
  INDEX(idx_parent) (parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

- `products` 表：

```sql
CREATE TABLE products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  description TEXT,
  price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  image_url VARCHAR(255),
  category_id INT,
  status ENUM('active','inactive') DEFAULT 'active',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(idx_category) (category_id),
  INDEX(idx_name) (name(50))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

- `orders` 与 `order_items`：

```sql
CREATE TABLE orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  total_amount DECIMAL(12,2) NOT NULL,
  status ENUM('pending','paid','shipped','completed','cancelled') DEFAULT 'pending',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  INDEX(idx_user) (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  product_id INT NOT NULL,
  quantity INT NOT NULL DEFAULT 1,
  unit_price DECIMAL(10,2) NOT NULL,
  INDEX(idx_order) (order_id),
  INDEX(idx_product) (product_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

- 其他表（favorites, complaints, product_views, violation_logs）按上文实体映射字段即可。

- 索引与分区策略（建议）：
  - 常查询条件上增加索引：`products.category_id`、`products.name`（前缀）和 `orders.user_id`、`order_items.order_id`。
  - 大表（如浏览记录）可按日期分区（按 `viewed_at`）以便归档。

---

**4.4 数据库可执行对象设计（视图 / 索引 / 触发器 / 存储过程）**

- 视图（示例）：

```sql
-- 管理视图：每个分类的商品数量
CREATE VIEW v_category_counts AS
SELECT c.id AS category_id, c.name AS category_name, COUNT(p.id) AS product_count
FROM categories c
LEFT JOIN products p ON p.category_id = c.id AND p.status='active'
GROUP BY c.id, c.name;
```

- 建议索引（已部分在 PDM 提到）：
  - `products (category_id)`，`products (name(50))`，`orders (user_id)`，`order_items (order_id, product_id)`。

- 触发器（示例）：

```sql
-- 在订单插入后，记录审计日志（示例）
CREATE TRIGGER tg_order_after_insert
AFTER INSERT ON orders
FOR EACH ROW
BEGIN
  INSERT INTO violation_logs (entity, message, level, created_at)
  VALUES ('order', CONCAT('New order created: ', NEW.id), 'info', NOW());
END;
```

- 存储过程（示例）：

```sql
-- 简单示例：按分类聚合销售额 (伪实现，需结合订单/订单明细字段)
DELIMITER $$
CREATE PROCEDURE sp_sales_by_category()
BEGIN
  SELECT c.id, c.name, SUM(oi.quantity * oi.unit_price) AS sales
  FROM categories c
  JOIN products p ON p.category_id = c.id
  JOIN order_items oi ON oi.product_id = p.id
  JOIN orders o ON o.id = oi.order_id AND o.status <> 'cancelled'
  GROUP BY c.id, c.name
  ORDER BY sales DESC;
END$$
DELIMITER ;
```

- 注意事项：实验环境中应谨慎使用触发器（性能与事务边界），复杂逻辑建议在应用层处理或使用存储过程配合异步/批处理。

---

**4.5 前后台交互与系统实现**

- 技术栈：
  - 后端：PHP + mysqli（或 PDO），MySQL (InnoDB)
  - 前端：Bootstrap 5，少量原生 JS 与 Chart.js（用于管理统计图表）
  - 部署/运行：WAMP 或 PHP 内置服务器 + 本地 MySQL

- API / 页面交互示例（主要端点/页面）：
  - `index.php`：商品列表（按分类/关键词）
  - `product.php?id=...`：商品详情（请求商品和相关推荐）
  - `cart.php`：购物车页面（session 中维护 item id/qty，后端查询 product 元数据）
  - `checkout.php`：生成订单（创建 `orders` 与 `order_items`）
  - `admin.php`：管理面板（查询视图/聚合数据，生成 Chart.js 数据）
  - AJAX 示例：`/api/favorite.php` 接收 `POST { product_id }`，返回 JSON { success: true }

- 数据流示例（加入购物车）:
  1. 前端点击“加入购物车” -> 向 `cart.php?action=add` 发起 POST（product_id, qty）或用 JS + fetch。
  2. 后端在 `$_SESSION['cart']` 中记录 product_id 和数量。
  3. 用户查看购物车，后端用 `SELECT id,name,price,image_url FROM products WHERE id IN (...)` 获取商品数据并计算总价。

- 认证与会话：
  - 使用 PHP `$_SESSION` 保存登录态，权限由 `users.role` 控制页面访问。

- 前端图表（管理员）交互：
  - 后端在 `admin.php` 聚合 SQL（如分类计数、订单状态计数），以 `json_encode()` 输出到 JS，Chart.js 读取并渲染饼图/柱状图。

---

**4.6 系统运行结果展示与验证步骤**

- 本地启动（WAMP 环境）：
  - 将项目放在 `www` 根目录，启动 Apache/MySQL。
  - 导入测试数据：

```bash
mysql -u root -p marketdb < sql/schema.sql
mysql -u root -p marketdb < sql/sample_data.sql
```

- 快速验证（PHP 内置服务器，可用于演示）：

```bash
# 在项目根目录运行
php -S localhost:8000
# 浏览器访问 http://localhost:8000/product.php?id=1
```

- 推荐验证示例 SQL：

```sql
-- 查询某商品的同类推荐（已在 product.php 使用）
SELECT id, name, price, image_url
FROM products
WHERE category_id = ? AND status='active' AND id <> ?
ORDER BY created_at DESC LIMIT 4;
```

- 购物车验证：
  - 在页面加入多个商品，访问 `cart.php`，确保商品图片显示来自 `products.image_url`，价格与小计计算正确。

- 管理面板统计验证示例：

```sql
-- 分类商品计数
SELECT c.id, c.name, COUNT(p.id) AS product_count
FROM categories c
LEFT JOIN products p ON p.category_id = c.id AND p.status='active'
GROUP BY c.id, c.name;

-- 订单状态分布
SELECT status, COUNT(*) AS cnt FROM orders GROUP BY status;
```

- 结果样例（示意表格）：
  - 分类计数：电子 12，蔬果 8，零食 20
  - 订单状态：pending 5, paid 10, shipped 7, completed 30

- 测试注意点与已修复问题摘要：
  - 已修复：`product.php` 推荐区未显示图片（修复：查询包含 `image_url`，页面按有无图片条件渲染）
  - 已修复：`cart.php` 使用 `picsum.photos` 生成随机图（修复：查询 `image_url` 并展示真实图片或占位）。

---

**附录：关键 SQL / 代码片段索引**

- 推荐查询（见 4.6）
- 购物车查询示例：

```php
$placeholders = implode(',', array_fill(0, count($itemIds), '?'));
$sql = "SELECT id, name, price, image_url FROM products WHERE id IN ($placeholders)";
```

- 管理端 Chart.js 数据输出（PHP -> JS 简要示例）：

```php
$categoryData = json_encode($categoryCountsArray);
// 在页面 <script> const categoryData = <?php echo $categoryData; ?>; </script>
```

---

若需要，我可以：
- 将本报告转换为 PDF（需要本地工具），
- 在 `docs` 中再添加一页 `实验步骤与截图.md`，包含实际截图占位与说明，
- 或根据你的实验数据填充样例输出表格。

文档已生成： `docs/04_database_and_system_design.md`。
