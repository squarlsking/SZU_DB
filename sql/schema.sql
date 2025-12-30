-- MarketProject 数据库架构与初始化数据
-- 说明：
-- 1) 使用 InnoDB，引擎支持外键；
-- 2) 每个表与字段均含中文 COMMENT，便于 PowerDesigner 展示；
-- 3) 明确 FOREIGN KEY 物理连接；
-- 4) 建立视图、索引、触发器、存储过程满足实验要求。

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 先删除高级对象以免依赖阻碍
DROP VIEW IF EXISTS view_product_info;
DROP TRIGGER IF EXISTS trg_user_freeze;
DROP PROCEDURE IF EXISTS proc_calc_total;

-- 按依赖关系删除表（先子后父）
DROP TABLE IF EXISTS violation_logs;
DROP TABLE IF EXISTS complaints;
DROP TABLE IF EXISTS order_details;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS carts;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS categories;
DROP TABLE IF EXISTS users;

SET FOREIGN_KEY_CHECKS = 1;

-- 1) users 表：含管理员/买家/卖家
CREATE TABLE users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '用户主键',
  username VARCHAR(50) NOT NULL UNIQUE COMMENT '用户名',
  password_hash VARCHAR(255) NOT NULL COMMENT '密码哈希',
  email VARCHAR(120) NULL COMMENT '邮箱',
  phone VARCHAR(30) NULL COMMENT '手机号',
  role ENUM('admin','buyer','seller') NOT NULL DEFAULT 'buyer' COMMENT '用户角色（管理员/买家/卖家）',
  status ENUM('active','frozen','deleted') NOT NULL DEFAULT 'active' COMMENT '用户状态（活跃/冻结/已删除）',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='用户表：含管理员/买家/卖家';

-- 2) categories 表：类别表
CREATE TABLE categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '类别主键',
  name VARCHAR(100) NOT NULL COMMENT '类别名称',
  parent_id BIGINT UNSIGNED NULL COMMENT '父类别主键',
  description VARCHAR(255) NULL COMMENT '类别说明',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (id),
  CONSTRAINT fk_categories_parent
    FOREIGN KEY (parent_id) REFERENCES categories(id)
    ON UPDATE RESTRICT ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='类别表';

-- 3) products 表：商品表（必须关联 seller_id 与 category_id）
CREATE TABLE products (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '商品主键',
  name VARCHAR(150) NOT NULL COMMENT '商品名称',
  description TEXT NULL COMMENT '商品描述',
  price DECIMAL(10,2) NOT NULL COMMENT '商品单价',
  stock INT NOT NULL DEFAULT 0 COMMENT '库存数量',
  status ENUM('draft','active','archived') NOT NULL DEFAULT 'active' COMMENT '商品状态（草稿/上架/归档）',
  seller_id BIGINT UNSIGNED NOT NULL COMMENT '卖家用户主键',
  category_id BIGINT UNSIGNED NOT NULL COMMENT '类别主键',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (id),
  CONSTRAINT fk_products_seller
    FOREIGN KEY (seller_id) REFERENCES users(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_products_category
    FOREIGN KEY (category_id) REFERENCES categories(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='商品表';

-- 4) carts 表：购物车表（关联买家）
CREATE TABLE carts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '购物车主键',
  buyer_id BIGINT UNSIGNED NOT NULL COMMENT '买家用户主键',
  status ENUM('active','checked_out','abandoned') NOT NULL DEFAULT 'active' COMMENT '购物车状态（活跃/已结算/已放弃）',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (id),
  CONSTRAINT fk_carts_buyer
    FOREIGN KEY (buyer_id) REFERENCES users(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='购物车表';

-- 5) orders 表：订单主表（关联买家，可选关联购物车）
CREATE TABLE orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '订单主键',
  buyer_id BIGINT UNSIGNED NOT NULL COMMENT '买家用户主键',
  cart_id BIGINT UNSIGNED NULL COMMENT '关联购物车主键',
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 COMMENT '订单总金额',
  status ENUM('pending','paid','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending' COMMENT '订单状态',
  payment_method VARCHAR(50) NULL COMMENT '支付方式',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT '更新时间',
  PRIMARY KEY (id),
  CONSTRAINT fk_orders_buyer
    FOREIGN KEY (buyer_id) REFERENCES users(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_orders_cart
    FOREIGN KEY (cart_id) REFERENCES carts(id)
    ON UPDATE RESTRICT ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='订单主表';

-- 6) order_details 表：订单详情表（关联订单、商品、卖家）
CREATE TABLE order_details (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '订单详情主键',
  order_id BIGINT UNSIGNED NOT NULL COMMENT '订单主键',
  product_id BIGINT UNSIGNED NOT NULL COMMENT '商品主键',
  seller_id BIGINT UNSIGNED NOT NULL COMMENT '卖家用户主键',
  quantity INT NOT NULL COMMENT '购买数量',
  unit_price DECIMAL(10,2) NOT NULL COMMENT '成交单价',
  line_total DECIMAL(12,2) AS (quantity * unit_price) STORED COMMENT '行小计（生成列）',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  PRIMARY KEY (id),
  CONSTRAINT fk_order_details_order
    FOREIGN KEY (order_id) REFERENCES orders(id)
    ON UPDATE RESTRICT ON DELETE CASCADE,
  CONSTRAINT fk_order_details_product
    FOREIGN KEY (product_id) REFERENCES products(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_order_details_seller
    FOREIGN KEY (seller_id) REFERENCES users(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='订单详情表';

-- 7) complaints 表：投诉表（关联订单、投诉人与被投诉人）
CREATE TABLE complaints (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '投诉主键',
  order_id BIGINT UNSIGNED NOT NULL COMMENT '关联订单主键',
  complainer_id BIGINT UNSIGNED NOT NULL COMMENT '投诉人用户主键',
  against_user_id BIGINT UNSIGNED NOT NULL COMMENT '被投诉用户主键',
  subject VARCHAR(150) NOT NULL COMMENT '投诉主题',
  content TEXT NULL COMMENT '投诉内容',
  status ENUM('open','processing','resolved','rejected') NOT NULL DEFAULT 'open' COMMENT '投诉状态',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  PRIMARY KEY (id),
  CONSTRAINT fk_complaints_order
    FOREIGN KEY (order_id) REFERENCES orders(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_complaints_complainer
    FOREIGN KEY (complainer_id) REFERENCES users(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_complaints_against
    FOREIGN KEY (against_user_id) REFERENCES users(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='投诉表';

-- 8) violation_logs 表：违规记录表（关联用户，可选关联订单/商品）
CREATE TABLE violation_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT '违规记录主键',
  user_id BIGINT UNSIGNED NOT NULL COMMENT '关联用户主键',
  order_id BIGINT UNSIGNED NULL COMMENT '关联订单主键（可空）',
  product_id BIGINT UNSIGNED NULL COMMENT '关联商品主键（可空）',
  type ENUM('spam','fraud','policy','quality') NOT NULL COMMENT '违规类型',
  severity ENUM('low','medium','high','critical') NOT NULL DEFAULT 'low' COMMENT '违规严重程度',
  description VARCHAR(255) NULL COMMENT '违规描述',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT '创建时间',
  PRIMARY KEY (id),
  CONSTRAINT fk_violation_user
    FOREIGN KEY (user_id) REFERENCES users(id)
    ON UPDATE RESTRICT ON DELETE RESTRICT,
  CONSTRAINT fk_violation_order
    FOREIGN KEY (order_id) REFERENCES orders(id)
    ON UPDATE RESTRICT ON DELETE SET NULL,
  CONSTRAINT fk_violation_product
    FOREIGN KEY (product_id) REFERENCES products(id)
    ON UPDATE RESTRICT ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='违规记录表';

-- 索引：商品名称索引
CREATE INDEX idx_product_name ON products(name);

-- 视图：商品信息视图（商品 + 类别 + 卖家）
CREATE OR REPLACE VIEW view_product_info AS
SELECT 
  p.id AS product_id,
  p.name AS product_name,
  p.price AS product_price,
  p.stock AS product_stock,
  p.status AS product_status,
  c.id AS category_id,
  c.name AS category_name,
  u.id AS seller_id,
  u.username AS seller_name
FROM products p
JOIN categories c ON p.category_id = c.id
JOIN users u ON p.seller_id = u.id;

-- 触发器：当用户被冻结时，归档其商品并记录一条违规日志
DELIMITER $$
CREATE TRIGGER trg_user_freeze
AFTER UPDATE ON users
FOR EACH ROW
BEGIN
  DECLARE v_archived_count INT DEFAULT 0;
  DECLARE v_restored_count INT DEFAULT 0;
  
  -- 冻结：归档商品
  IF NEW.status = 'frozen' AND OLD.status <> 'frozen' THEN
    UPDATE products SET status = 'archived' WHERE seller_id = NEW.id;
    SET v_archived_count = ROW_COUNT();
    INSERT INTO violation_logs(user_id, order_id, product_id, type, severity, description, created_at)
    VALUES (
      NEW.id,
      NULL,
      NULL,
      'policy',
      'medium',
      CONCAT('用户被冻结，相关商品自动归档，归档商品数量: ', v_archived_count),
      NOW()
    );
  END IF;
  
  -- 解冻：恢复商品为活跃状态
  IF NEW.status = 'active' AND OLD.status = 'frozen' THEN
    UPDATE products SET status = 'active' WHERE seller_id = NEW.id AND status = 'archived';
    SET v_restored_count = ROW_COUNT();
    INSERT INTO violation_logs(user_id, order_id, product_id, type, severity, description, created_at)
    VALUES (
      NEW.id,
      NULL,
      NULL,
      'policy',
      'low',
      CONCAT('用户已解冻，相关商品自动恢复上架，恢复商品数量: ', v_restored_count),
      NOW()
    );
  END IF;
END$$
DELIMITER ;

-- 存储过程：计算订单总金额并写回订单
DELIMITER $$
CREATE PROCEDURE proc_calc_total(IN p_order_id BIGINT, OUT p_total DECIMAL(12,2))
COMMENT '计算指定订单的总金额，并更新 orders.total_amount'
BEGIN
  SELECT COALESCE(SUM(quantity * unit_price), 0.00)
    INTO p_total
  FROM order_details
  WHERE order_id = p_order_id;

  UPDATE orders SET total_amount = p_total WHERE id = p_order_id;
END$$
DELIMITER ;

-- 初始化数据（每表 3 条）

-- users
INSERT INTO users (username, password_hash, email, phone, role, status)
VALUES
  ('admin', 'hash_admin', 'admin@example.com', '13800000000', 'admin', 'active'),
  ('buyer_zhang', 'hash_buyer1', 'zhang@example.com', '13900000001', 'buyer', 'active'),
  ('seller_wang', 'hash_seller1', 'wang@example.com', '13700000002', 'seller', 'active');

-- categories
INSERT INTO categories (name, parent_id, description)
VALUES
  ('电子数码', NULL, '电子类产品'),
  ('服饰鞋包', NULL, '时尚服饰与配件'),
  ('家居生活', NULL, '家居日用');

-- products（卖家：seller_wang，类别引用上面的三个）
INSERT INTO products (name, description, price, stock, status, seller_id, category_id)
VALUES
  ('智能手机A1', '高性能智能手机', 3999.99, 50, 'active', (SELECT id FROM users WHERE username='seller_wang'), (SELECT id FROM categories WHERE name='电子数码')),
  ('纯棉T恤', '舒适透气纯棉T恤', 99.99, 200, 'active', (SELECT id FROM users WHERE username='seller_wang'), (SELECT id FROM categories WHERE name='服饰鞋包')),
  ('家用吸尘器', '强力静音吸尘器', 699.00, 30, 'active', (SELECT id FROM users WHERE username='seller_wang'), (SELECT id FROM categories WHERE name='家居生活'));

-- carts（买家：buyer_zhang）
INSERT INTO carts (buyer_id, status)
VALUES
  ((SELECT id FROM users WHERE username='buyer_zhang'), 'active'),
  ((SELECT id FROM users WHERE username='buyer_zhang'), 'checked_out'),
  ((SELECT id FROM users WHERE username='buyer_zhang'), 'abandoned');

-- orders（关联 carts 与 buyer）
INSERT INTO orders (buyer_id, cart_id, total_amount, status, payment_method)
VALUES
  ((SELECT id FROM users WHERE username='buyer_zhang'), (SELECT MIN(id) FROM carts), 0.00, 'pending', 'alipay'),
  ((SELECT id FROM users WHERE username='buyer_zhang'), (SELECT MIN(id) + 1 FROM carts), 0.00, 'paid', 'wechat'),
  ((SELECT id FROM users WHERE username='buyer_zhang'), (SELECT MIN(id) + 2 FROM carts), 0.00, 'cancelled', 'bank');

-- order_details（3 条分布于前两个订单）
INSERT INTO order_details (order_id, product_id, seller_id, quantity, unit_price)
VALUES
  ((SELECT MIN(id) FROM orders), (SELECT id FROM products WHERE name='智能手机A1'), (SELECT id FROM users WHERE username='seller_wang'), 1, 3999.99),
  ((SELECT MIN(id) + 1 FROM orders), (SELECT id FROM products WHERE name='纯棉T恤'), (SELECT id FROM users WHERE username='seller_wang'), 2, 99.99),
  ((SELECT MIN(id) + 1 FROM orders), (SELECT id FROM products WHERE name='家用吸尘器'), (SELECT id FROM users WHERE username='seller_wang'), 1, 699.00);

-- complaints（买家投诉卖家）
INSERT INTO complaints (order_id, complainer_id, against_user_id, subject, content, status)
VALUES
  ((SELECT MIN(id) FROM orders), (SELECT id FROM users WHERE username='buyer_zhang'), (SELECT id FROM users WHERE username='seller_wang'), '质量问题', '手机屏幕有划痕', 'open'),
  ((SELECT MIN(id) + 1 FROM orders), (SELECT id FROM users WHERE username='buyer_zhang'), (SELECT id FROM users WHERE username='seller_wang'), '发货慢', '超过承诺时间未发货', 'processing'),
  ((SELECT MIN(id) + 2 FROM orders), (SELECT id FROM users WHERE username='buyer_zhang'), (SELECT id FROM users WHERE username='seller_wang'), '退款问题', '申请退款进度缓慢', 'resolved');

-- violation_logs（示例违规记录，关联用户/订单/商品）
INSERT INTO violation_logs (user_id, order_id, product_id, type, severity, description)
VALUES
  ((SELECT id FROM users WHERE username='seller_wang'), (SELECT MIN(id) FROM orders), (SELECT id FROM products WHERE name='纯棉T恤'), 'policy', 'low', '商品描述不规范'),
  ((SELECT id FROM users WHERE username='seller_wang'), (SELECT MIN(id) + 1 FROM orders), (SELECT id FROM products WHERE name='家用吸尘器'), 'quality', 'medium', '收到用户质量投诉'),
  ((SELECT id FROM users WHERE username='seller_wang'), NULL, (SELECT id FROM products WHERE name='智能手机A1'), 'fraud', 'high', '异常价格波动');

-- 使用存储过程计算示例订单总金额（可在需要时调用）
-- 示例：
-- CALL proc_calc_total((SELECT MIN(id) FROM orders), @total);
-- SELECT @total AS total_amount;
