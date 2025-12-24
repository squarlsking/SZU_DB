<?php
/**
 * 数据库连接配置（mysqli 原生）
 * 主机：localhost，用户：root，密码：空，数据库：market_db
 * 中文编码：utf8mb4
 */

$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'market_db';

/**
 * 获取数据库连接
 * @return mysqli 连接对象
 */
function get_db_connection(): mysqli {
    global $DB_HOST, $DB_USER, $DB_PASS, $DB_NAME;
    $conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
    if ($conn->connect_error) {
        die('数据库连接失败：' . $conn->connect_error);
    }
    // 设置字符集
    if (!$conn->set_charset('utf8mb4')) {
        // 失败不致命，但提示
        // echo '设置字符集失败：' . $conn->error;
    }
    return $conn;
}

/**
 * 安全关闭连接
 */
function close_db_connection(?mysqli $conn): void {
    if ($conn instanceof mysqli) {
        $conn->close();
    }
}
