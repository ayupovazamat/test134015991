#!/usr/bin/env php
<?php
/**
 * Скрипт инициализации базы данных shop.db тестовыми данными.
 *
 * Заполняет таблицы clients, merchandise (с полем price) и orders
 * (часть заказов со статусом 'complete', часть — 'new').
 *
 * Запускать перед первым импортом:
 *   php init_db.php
 *
 * При повторном запуске пересоздаёт базу с нуля.
 */

declare(strict_types=1);

const DB_FILE = __DIR__ . '/shop.db';

function initDatabase(): void
{
    if (file_exists(DB_FILE)) {
        unlink(DB_FILE);
    }

    $db = new SQLite3(DB_FILE);
    $db->exec('PRAGMA foreign_keys = ON;');

    $db->exec('
        CREATE TABLE clients (
            id   INTEGER PRIMARY KEY,
            name TEXT NOT NULL
        );
    ');

    $db->exec('
        CREATE TABLE merchandise (
            id    INTEGER PRIMARY KEY,
            name  TEXT NOT NULL,
            price REAL NOT NULL DEFAULT 0
        );
    ');

    $db->exec('
        CREATE TABLE orders (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            item_id     INTEGER NOT NULL,
            customer_id INTEGER NOT NULL,
            comment     TEXT,
            status      TEXT NOT NULL DEFAULT \'new\'
                        CHECK(status IN (\'new\', \'complete\')),
            order_date  DATE NOT NULL DEFAULT (DATE(\'now\')),
            FOREIGN KEY (item_id) REFERENCES merchandise(id),
            FOREIGN KEY (customer_id) REFERENCES clients(id)
        );
    ');

    // Клиенты
    $clients = [
        [1, 'Иванов Иван'],
        [2, 'Петрова Анна'],
        [3, 'Сидоров Пётр'],
        [4, 'Козлова Мария'],
        [5, 'Новиков Алексей'],
        [6, 'Морозова Елена'],
        [7, 'Волков Дмитрий'],
        [8, 'Соколова Ольга'],
    ];

    $stmtClient = $db->prepare('INSERT INTO clients (id, name) VALUES (:id, :name)');
    foreach ($clients as [$id, $name]) {
        $stmtClient->bindValue(':id', $id, SQLITE3_INTEGER);
        $stmtClient->bindValue(':name', $name, SQLITE3_TEXT);
        $stmtClient->execute();
    }

    // Товары с ценами
    $merchandise = [
        [1, 'Смартфон', 29999.00],
        [2, 'Наушники', 4999.00],
        [3, 'Ноутбук', 65999.00],
        [4, 'Планшет', 24999.00],
        [5, 'Клавиатура', 3499.00],
        [6, 'Монитор', 18999.00],
        [7, 'Мышь', 1299.00],
        [8, 'Веб-камера', 3999.00],
        [9, 'Принтер', 12999.00],
        [10, 'Роутер', 5999.00],
    ];

    $stmtMerch = $db->prepare('INSERT INTO merchandise (id, name, price) VALUES (:id, :name, :price)');
    foreach ($merchandise as [$id, $name, $price]) {
        $stmtMerch->bindValue(':id', $id, SQLITE3_INTEGER);
        $stmtMerch->bindValue(':name', $name, SQLITE3_TEXT);
        $stmtMerch->bindValue(':price', $price, SQLITE3_FLOAT);
        $stmtMerch->execute();
    }

    // Существующие заказы (для тестирования SQL-запросов)
    $orders = [
        // Клиент 1 — активный, много заказов
        [1, 1, 'Первый заказ', 'complete', '-30 days'],
        [2, 1, 'Повторный заказ', 'complete', '-20 days'],
        [3, 1, 'Недавний заказ', 'new', '-2 days'],
        [1, 1, 'Ещё один заказ', 'complete', '-1 days'],

        // Клиент 2 — активный
        [4, 2, 'Заказ планшета', 'complete', '-5 days'],
        [5, 2, 'Заказ клавиатуры', 'new', '-3 days'],

        // Клиент 3 — заказы только старые (> 7 дней)
        [6, 3, 'Старый заказ', 'complete', '-15 days'],
        [7, 3, 'Ещё старый', 'new', '-10 days'],

        // Клиент 4 — один заказ
        [8, 4, 'Единственный заказ', 'complete', '-4 days'],

        // Клиент 5 — много заказов, высокая сумма
        [3, 5, 'Ноутбук', 'complete', '-6 days'],
        [3, 5, 'Второй ноутбук', 'complete', '-8 days'],
        [6, 5, 'Монитор', 'new', '-1 days'],

        // Клиент 6 — без заказов за последние 7 дней (только старые)
        [9, 6, 'Принтер', 'complete', '-20 days'],

        // Клиент 7 — без заказов вообще (для запроса a)

        // Клиент 8 — один недавний заказ
        [7, 8, 'Мышь', 'new', '-1 days'],

        // Товар 10 (Роутер) — без complete-заказов (только new, если будет импорт)
    ];

    $stmtOrder = $db->prepare('
        INSERT INTO orders (item_id, customer_id, comment, status, order_date)
        VALUES (:item_id, :customer_id, :comment, :status, DATE(\'now\', :offset))
    ');

    foreach ($orders as [$itemId, $customerId, $comment, $status, $offset]) {
        $stmtOrder->bindValue(':item_id', $itemId, SQLITE3_INTEGER);
        $stmtOrder->bindValue(':customer_id', $customerId, SQLITE3_INTEGER);
        $stmtOrder->bindValue(':comment', $comment, SQLITE3_TEXT);
        $stmtOrder->bindValue(':status', $status, SQLITE3_TEXT);
        $stmtOrder->bindValue(':offset', $offset, SQLITE3_TEXT);
        $stmtOrder->execute();
    }

    $db->close();

    echo "База данных инициализирована: " . DB_FILE . "\n";
    echo "Клиентов: " . count($clients) . "\n";
    echo "Товаров: " . count($merchandise) . "\n";
    echo "Заказов: " . count($orders) . "\n";
}

try {
    initDatabase();
} catch (Exception $e) {
    fwrite(STDERR, "Ошибка инициализации: {$e->getMessage()}\n");
    exit(1);
}
