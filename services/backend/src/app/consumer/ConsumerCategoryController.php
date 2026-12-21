<?php
declare(strict_types=1);

namespace app\consumer;

use think\Request;
use think\Response;

/**
 * UI 预览样例分类树。
 * 非正式分类字典：不读取正式分类表、不宣称上线类目。
 * A 线正式消费者分类契约到位后，应替换为真实投影并移除此 fixture。
 */
final class ConsumerCategoryController
{
    public static function listing(Request $request): Response
    {
        $query = $request->get(false);
        $allowed = [];
        foreach (array_keys($query) as $key) {
            if (!in_array($key, $allowed, true)) {
                return json([
                    'code' => 'VALIDATION_ERROR',
                    'message' => 'VALIDATION_ERROR',
                ], 422)->header(['Cache-Control' => 'no-store']);
            }
        }

        return json([
            'data' => self::tree(),
        ])->header(['Cache-Control' => 'no-store']);
    }

    /** @return array<string,mixed> */
    private static function tree(): array
    {
        $recommended = [
            self::child('fixture-sub-fruit', '水果生鲜', '/static/category/fruit.png'),
            self::child('fixture-sub-vegetable', '蔬菜菌菇', '/static/category/vegetable.png'),
            self::child('fixture-sub-meat', '肉禽蛋品', '/static/category/meat.png'),
            self::child('fixture-sub-seafood', '海鲜水产', '/static/category/seafood.png'),
            self::child('fixture-sub-oil', '粮油调味', '/static/category/oil.png'),
            self::child('fixture-sub-snacks', '休闲零食', '/static/category/snacks.png'),
            self::child('fixture-sub-milk', '乳品饮料', '/static/category/milk.png'),
            self::child('fixture-sub-frozen', '速食冻品', '/static/category/frozen.png'),
        ];

        $items = [
            self::parent('fixture-cat-recommended', '推荐分类', $recommended),
            self::parent('fixture-cat-fresh', '食品生鲜', array_slice($recommended, 0, 4)),
            self::parent('fixture-cat-cleaning', '日用清洁', []),
            self::parent('fixture-cat-beauty', '美妆个护', []),
            self::parent('fixture-cat-appliance', '家用电器', []),
            self::parent('fixture-cat-digital', '数码产品', []),
            self::parent('fixture-cat-home', '家居家纺', []),
            self::parent('fixture-cat-fashion', '服饰鞋包', []),
            self::parent('fixture-cat-sports', '运动户外', []),
            self::parent('fixture-cat-baby', '母婴用品', []),
            self::parent('fixture-cat-more', '更多分类', []),
        ];

        return [
            'items' => $items,
            'source' => 'ui_fixture',
            'preview' => true,
            'note' => '本地 UI 预览样例分类树，非正式分类字典；正式分类 ID/名称/封面待 A 线消费者目录契约。',
        ];
    }

    /** @param list<array<string,mixed>> $children */
    private static function parent(string $id, string $name, array $children): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'children' => $children,
            'preview' => true,
        ];
    }

    private static function child(string $id, string $name, string $cover): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'cover_url' => $cover,
            'preview' => true,
        ];
    }
}
