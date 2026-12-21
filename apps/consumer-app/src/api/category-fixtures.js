/**
 * UI 预览样例分类树。非正式消费者分类字典；正式 ID/名称/封面待 A 线目录契约。
 * cover_url 仅指向本地视觉样例图，不作为生产媒资。
 */

function child(id, name, cover) {
  return {
    id,
    name,
    cover_url: cover,
    preview: true,
  }
}

const RECOMMENDED_CHILDREN = [
  child('fixture-sub-fruit', '水果生鲜', '/static/category/fruit.png'),
  child('fixture-sub-vegetable', '蔬菜菌菇', '/static/category/vegetable.png'),
  child('fixture-sub-meat', '肉禽蛋品', '/static/category/meat.png'),
  child('fixture-sub-seafood', '海鲜水产', '/static/category/seafood.png'),
  child('fixture-sub-oil', '粮油调味', '/static/category/oil.png'),
  child('fixture-sub-snacks', '休闲零食', '/static/category/snacks.png'),
  child('fixture-sub-milk', '乳品饮料', '/static/category/milk.png'),
  child('fixture-sub-frozen', '速食冻品', '/static/category/frozen.png'),
]

const CATEGORY_TREE = [
  {
    id: 'fixture-cat-recommended',
    name: '推荐分类',
    children: RECOMMENDED_CHILDREN,
    preview: true,
  },
  {
    id: 'fixture-cat-fresh',
    name: '食品生鲜',
    children: RECOMMENDED_CHILDREN.slice(0, 4),
    preview: true,
  },
  {
    id: 'fixture-cat-cleaning',
    name: '日用清洁',
    children: [],
    preview: true,
  },
  {
    id: 'fixture-cat-beauty',
    name: '美妆个护',
    children: [],
    preview: true,
  },
  {
    id: 'fixture-cat-appliance',
    name: '家用电器',
    children: [],
    preview: true,
  },
  {
    id: 'fixture-cat-digital',
    name: '数码产品',
    children: [],
    preview: true,
  },
  {
    id: 'fixture-cat-home',
    name: '家居家纺',
    children: [],
    preview: true,
  },
  {
    id: 'fixture-cat-fashion',
    name: '服饰鞋包',
    children: [],
    preview: true,
  },
  {
    id: 'fixture-cat-sports',
    name: '运动户外',
    children: [],
    preview: true,
  },
  {
    id: 'fixture-cat-baby',
    name: '母婴用品',
    children: [],
    preview: true,
  },
  {
    id: 'fixture-cat-more',
    name: '更多分类',
    children: [],
    preview: true,
  },
]

export function buildCategoryFixtureTree() {
  return {
    items: CATEGORY_TREE.map((item) => ({
      ...item,
      children: Array.isArray(item.children) ? item.children.map((childItem) => ({ ...childItem })) : [],
    })),
    source: 'ui_fixture',
    preview: true,
    note: '本地 UI 预览样例分类树，非正式分类字典；正式分类 ID/名称/封面待 A 线消费者目录契约。',
  }
}
