#!/usr/bin/env php
<?php
/**
 * Скрипт импорта заказов из текстового файла в SQLite-базу shop.db.
 *
 * Использование:
 *   php import_orders.php <путь_к_файлу>
 *
 * Инициализация тестовых данных выполняется отдельным скриптом init_db.php.
 * См. README.md для полной инструкции.
 */

declare(strict_types=1);

const DB_FILE = __DIR__ . '/shop.db';
const ERRORS_FILE = __DIR__ . '/errors.txt';

/**
 * Создаёт подключение к SQLite и таблицы, если база ещё не существует.
 */
function connectDatabase(): SQLite3
{
    $db = new SQLite3(DB_FILE);

    $db->exec('PRAGMA foreign_keys = ON;');

    $db->exec('
        CREATE TABLE IF NOT EXISTS clients (
            id   INTEGER PRIMARY KEY,
            name TEXT NOT NULL
        );
    ');

    $db->exec('
        CREATE TABLE IF NOT EXISTS merchandise (
            id    INTEGER PRIMARY KEY,
            name  TEXT NOT NULL,
            price REAL NOT NULL DEFAULT 0
        );
    ');

    $db->exec('
        CREATE TABLE IF NOT EXISTS orders (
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

    return $db;
}

/**
 * Проверяет существование записи в таблице по ID.
 */
function recordExists(SQLite3 $db, string $table, int $id): bool
{
    $allowedTables = ['clients', 'merchandise'];
    if (!in_array($table, $allowedTables, true)) {
        throw new InvalidArgumentException("Недопустимая таблица: {$table}");
    }

    $stmt = $db->prepare("SELECT 1 FROM {$table} WHERE id = :id LIMIT 1");
    $stmt->bindValue(':id', $id, SQLITE3_INTEGER);

    $result = $stmt->execute();
    $row = $result->fetchArray(SQLITE3_ASSOC);
    $result->finalize();

    return $row !== false;
}

/**
 * Добавляет строку в файл ошибок.
 */
function logError(string $line): void
{
    file_put_contents(ERRORS_FILE, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

/**
 * Обрабатывает одну строку входного файла.
 *
 * @return bool true — успешно импортировано, false — ошибка
 */
function processLine(SQLite3 $db, string $line): bool
{
    // Сохраняем исходную строку (без символа перевода строки) для файла ошибок.
    $originalLine = rtrim($line, "\r\n");
    $trimmedLine = trim($originalLine);

    if ($trimmedLine === '') {
        logError($originalLine);
        return false;
    }

    $fields = str_getcsv($trimmedLine, ';');

    if (count($fields) !== 3) {
        logError($originalLine);
        return false;
    }

    [$itemIdRaw, $customerIdRaw, $comment] = $fields;

    if (!ctype_digit(trim($itemIdRaw)) || !ctype_digit(trim($customerIdRaw))) {
        logError($originalLine);
        return false;
    }

    $itemId = (int) $itemIdRaw;
    $customerId = (int) $customerIdRaw;

    if ($itemId <= 0 || $customerId <= 0) {
        logError($originalLine);
        return false;
    }

    if (!recordExists($db, 'merchandise', $itemId) || !recordExists($db, 'clients', $customerId)) {
        logError($originalLine);
        return false;
    }

    $stmt = $db->prepare('
        INSERT INTO orders (item_id, customer_id, comment, status, order_date)
        VALUES (:item_id, :customer_id, :comment, \'new\', DATE(\'now\'))
    ');
    $stmt->bindValue(':item_id', $itemId, SQLITE3_INTEGER);
    $stmt->bindValue(':customer_id', $customerId, SQLITE3_INTEGER);
    $stmt->bindValue(':comment', $comment, SQLITE3_TEXT);

    if ($stmt->execute() === false) {
        logError($originalLine);
        return false;
    }

    return true;
}

/**
 * Точка входа.
 */
function main(array $argv): int
{
    if (count($argv) < 2) {
        fwrite(STDERR, "Использование: php import_orders.php <путь_к_файлу>\n");
        return 1;
    }

    $inputFile = $argv[1];

    if (!is_readable($inputFile)) {
        fwrite(STDERR, "Ошибка: файл не найден или недоступен для чтения: {$inputFile}\n");
        return 1;
    }

    try {
        $db = connectDatabase();
    } catch (Exception $e) {
        fwrite(STDERR, "Ошибка подключения к базе данных: {$e->getMessage()}\n");
        return 1;
    }

    $successCount = 0;
    $errorCount = 0;

    $handle = fopen($inputFile, 'r');
    if ($handle === false) {
        fwrite(STDERR, "Ошибка: не удалось открыть файл: {$inputFile}\n");
        return 1;
    }

    try {
        $db->exec('BEGIN TRANSACTION;');

        while (($line = fgets($handle)) !== false) {
            if (processLine($db, $line)) {
                $successCount++;
            } else {
                $errorCount++;
            }
        }

        $db->exec('COMMIT;');
    } catch (Exception $e) {
        $db->exec('ROLLBACK;');
        fwrite(STDERR, "Ошибка при обработке данных: {$e->getMessage()}\n");
        fclose($handle);
        return 1;
    }

    fclose($handle);

    echo "Импорт завершён.\n";
    echo "Успешно обработано строк: {$successCount}\n";
    echo "Строк с ошибками: {$errorCount}\n";

    if ($errorCount > 0) {
        echo "Ошибки записаны в файл: " . ERRORS_FILE . "\n";
    }

    return 0;
}

exit(main($argv));
