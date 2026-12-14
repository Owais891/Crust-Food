<?php
$_SERVER['SCRIPT_NAME'] = '/crust-food/tests/menu_preservation_test.php';
$_SERVER['HTTP_HOST'] = 'localhost';

require_once __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/database.php';

$pdo = db();
$failed = 0;

$chicken = $pdo->prepare(
    "SELECT price, image FROM food_items WHERE name = 'Chicken Cheese Burger'"
);
$chicken->execute();
$chickenRow = $chicken->fetch();
$checks = [
    'Chicken Cheese Burger price remains 550' =>
        $chickenRow && (float)$chickenRow['price'] === 550.0,
    'Chicken Cheese Burger image remains bundled' =>
        $chickenRow && $chickenRow['image'] === 'menu-chicken-cheese-burger.jpg',
];

$drinkStmt = $pdo->prepare(
    "SELECT s.size_name, s.price
     FROM food_item_sizes s
     JOIN food_items f ON f.id = s.food_id
     WHERE f.name = 'Cold Drink'
     ORDER BY s.sort_order"
);
$drinkStmt->execute();
$drinks = [];
foreach ($drinkStmt->fetchAll() as $row) {
    $drinks[$row['size_name']] = (float)$row['price'];
}
$expectedDrinks = [
    '300ml' => 80.0,
    '500ml' => 120.0,
    '1 Litre' => 150.0,
    '1.5 Litre' => 200.0,
    '2.5 Litre' => 250.0,
];
$checks['Cold Drink sizes remain correctly priced'] =
    $drinks === $expectedDrinks;

$missingImage = $pdo->query(
    "SELECT COUNT(*) FROM food_items
     WHERE is_active = 1
       AND (image IS NULL OR image = '')"
)->fetchColumn();
$checks['Listed products have images'] = (int)$missingImage === 0;

foreach ($checks as $label => $passed) {
    if ($passed) {
        echo "PASS: {$label}\n";
    } else {
        fwrite(STDERR, "FAIL: {$label}\n");
        $failed++;
    }
}

exit($failed === 0 ? 0 : 1);
