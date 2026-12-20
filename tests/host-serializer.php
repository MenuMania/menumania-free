<?php

declare(strict_types=1);

use MenuMania\\Free\\Host\\MenuSnapshotSerializer;
use MenuMania\\FreeCore\\Application\\ReadModel\\CategoryView;
use MenuMania\\FreeCore\\Application\\ReadModel\\MenuItemView;
use MenuMania\\FreeCore\\Application\\ReadModel\\MenuView;

require dirname(__DIR__) . '/bootstrap.php';

function assertHostSame($expected, $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

$item = new MenuItemView('item-1', 'قهوه', 'توضیح', 85000, true, true, 0, 'media-1');
$unavailable = new MenuItemView('item-2', 'چای', null, 40000, false, false, 1, null);
$category = new CategoryView('category-1', 'نوشیدنی', 0, true, [$item, $unavailable]);
$menu = new MenuView('menu-1', 'کافه نمونه', true, [$category]);

$merchant = MenuSnapshotSerializer::merchant($menu);
assertHostSame('menu-1', $merchant['id'], 'Merchant snapshot must expose the menu id.');
assertHostSame('نوشیدنی', $merchant['categories'][0]['title'], 'Merchant snapshot must expose category data.');
assertHostSame(85000, $merchant['categories'][0]['items'][0]['priceToman'], 'Merchant price must remain an integer in toman.');
assertHostSame(false, $merchant['categories'][0]['items'][1]['active'], 'Merchant snapshot must preserve item active state.');
assertHostSame(false, $merchant['categories'][0]['items'][1]['available'], 'Merchant snapshot must preserve availability independently.');

$guest = MenuSnapshotSerializer::guest($menu, static function (string $reference): ?string {
    return $reference === 'media-1' ? '/cafe/media/media-1' : null;
});
assertHostSame(1, $guest['schemaVersion'], 'Guest document must use schema version 1.');
assertHostSame('/cafe/media/media-1', $guest['menu']['categories'][0]['items'][0]['imageUrl'], 'Guest image URLs must be resolved by the host.');
assertHostSame(null, $guest['menu']['categories'][0]['items'][1]['imageUrl'], 'Missing media must serialize as a null image URL.');
assertHostSame(false, $guest['menu']['categories'][0]['items'][1]['available'], 'Guest snapshot must preserve unavailable state.');

echo "Host serializer tests passed.\\n";
