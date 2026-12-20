<?php

declare(strict_types=1);

namespace MenuMania\\Free\\Host;

use MenuMania\\FreeCore\\Application\\ReadModel\\CategoryView;
use MenuMania\\FreeCore\\Application\\ReadModel\\MenuItemView;
use MenuMania\\FreeCore\\Application\\ReadModel\\MenuView;

final class MenuSnapshotSerializer
{
    /** @return array{id:string,title:string,active:bool,categories:array<int,array<string,mixed>>} */
    public static function merchant(MenuView $menu): array
    {
        $categories = [];
        foreach ($menu->categories() as $category) {
            $items = [];
            foreach ($category->items() as $item) {
                $items[] = self::merchantItem($item);
            }
            $categories[] = [
                'id' => $category->id(),
                'title' => $category->title(),
                'sortOrder' => $category->sortOrder(),
                'active' => $category->isActive(),
                'items' => $items,
            ];
        }

        return [
            'id' => $menu->id(),
            'title' => $menu->title(),
            'active' => $menu->isActive(),
            'categories' => $categories,
        ];
    }

    /** @return array{schemaVersion:int,menu:array<string,mixed>} */
    public static function guest(MenuView $menu, callable $publicImageUrl): array
    {
        $categories = [];
        foreach ($menu->categories() as $category) {
            $items = [];
            foreach ($category->items() as $item) {
                $reference = $item->mediaReference();
                $imageUrl = $reference === null ? null : $publicImageUrl($reference);
                if ($imageUrl !== null && !is_string($imageUrl)) {
                    throw new \\UnexpectedValueException('The public image URL resolver must return a string or null.');
                }
                $items[] = [
                    'id' => $item->id(),
                    'title' => $item->title(),
                    'description' => $item->description(),
                    'priceToman' => $item->priceToman(),
                    'available' => $item->isAvailable(),
                    'active' => $item->isActive(),
                    'sortOrder' => $item->sortOrder(),
                    'imageUrl' => $imageUrl,
                ];
            }
            $categories[] = [
                'id' => $category->id(),
                'title' => $category->title(),
                'active' => $category->isActive(),
                'sortOrder' => $category->sortOrder(),
                'items' => $items,
            ];
        }

        return [
            'schemaVersion' => 1,
            'menu' => [
                'id' => $menu->id(),
                'title' => $menu->title(),
                'active' => $menu->isActive(),
                'categories' => $categories,
            ],
        ];
    }

    /** @return array<string,mixed> */
    private static function merchantItem(MenuItemView $item): array
    {
        return [
            'id' => $item->id(),
            'title' => $item->title(),
            'description' => $item->description(),
            'priceToman' => $item->priceToman(),
            'available' => $item->isAvailable(),
            'active' => $item->isActive(),
            'sortOrder' => $item->sortOrder(),
            'mediaReference' => $item->mediaReference(),
        ];
    }
}
