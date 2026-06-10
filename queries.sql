-- =============================================================================
-- SQL-запросы для анализа заказов (SQLite)
-- =============================================================================

-- a) Имена клиентов, которые не делали заказы в последние 7 дней.
--    Учитываются заказы с любым статусом.
SELECT c.name
FROM clients c
WHERE c.id NOT IN (
    SELECT DISTINCT o.customer_id
    FROM orders o
    WHERE o.order_date >= DATE('now', '-7 days')
);

-- b) Имена 5 клиентов с наибольшим количеством заказов.
--    При равном количестве — сортировка по имени (по возрастанию).
SELECT c.name
FROM clients c
INNER JOIN orders o ON c.id = o.customer_id
GROUP BY c.id, c.name
ORDER BY COUNT(*) DESC, c.name ASC
LIMIT 5;

-- c) Имена 10 клиентов с наибольшей суммой заказов.
--    Примечание: базовая схема merchandise (id, name) расширена полем price (REAL),
--    так как стоимость товара не хранится в orders. Сумма заказов клиента =
--    SUM(merchandise.price) по всем его заказам (любой статус).
--    При равной сумме — сортировка по имени (по возрастанию).
SELECT c.name
FROM clients c
INNER JOIN orders o ON c.id = o.customer_id
INNER JOIN merchandise m ON o.item_id = m.id
GROUP BY c.id, c.name
ORDER BY SUM(m.price) DESC, c.name ASC
LIMIT 10;

-- d) Имена товаров, по которым не было доставленных заказов (status = 'complete').
SELECT m.name
FROM merchandise m
WHERE m.id NOT IN (
    SELECT DISTINCT o.item_id
    FROM orders o
    WHERE o.status = 'complete'
);
