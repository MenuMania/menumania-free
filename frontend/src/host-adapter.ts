import type { MerchantPanelAdapter } from "../../vendor/menumania/free-core/frontend/src/merchant-panel/adapter";

const basePath = document.querySelector<HTMLMetaElement>('meta[name="menumania-base-path"]')?.content ?? "";
const csrfToken = document.querySelector<HTMLMetaElement>('meta[name="menumania-csrf-token"]')?.content ?? "";

async function readJson(response: Response): Promise<any> {
  if (response.status === 401) {
    window.location.assign(basePath + "/login");
    throw new Error("Authentication required.");
  }
  if (!response.ok) throw new Error("Menu API request failed.");
  return response.json();
}

async function mutate(action: string, values: Record<string, unknown> = {}): Promise<any> {
  const response = await fetch(basePath + "/api/merchant/action", {
    method: "POST",
    credentials: "same-origin",
    headers: {
      "Content-Type": "application/json",
      "X-CSRF-Token": csrfToken
    },
    body: JSON.stringify({ action, ...values })
  });
  return readJson(response);
}

export const merchantAdapter: MerchantPanelAdapter = {
  async getMenu() {
    const response = await fetch(basePath + "/api/merchant/menu", {
      method: "GET",
      credentials: "same-origin",
      headers: { "Accept": "application/json" }
    });
    return readJson(response);
  },
  async createCategory(title) {
    const result = await mutate("create_category", { title });
    return result.menu.categories[result.menu.categories.length - 1];
  },
  async renameCategory(categoryId, title) {
    const result = await mutate("rename_category", { categoryId, title });
    return result.menu.categories.find((category: { id: string }) => category.id === categoryId);
  },
  async activateCategory(categoryId) {
    const result = await mutate("activate_category", { categoryId });
    return result.menu.categories.find((category: { id: string }) => category.id === categoryId);
  },
  async deactivateCategory(categoryId) {
    const result = await mutate("deactivate_category", { categoryId });
    return result.menu.categories.find((category: { id: string }) => category.id === categoryId);
  },
  async createMenuItem(input) {
    const result = await mutate("create_menu_item", input);
    const category = result.menu.categories.find((entry: { id: string }) => entry.id === input.categoryId);
    return category.items[category.items.length - 1];
  },
  async updateMenuItem(input) {
    const result = await mutate("update_menu_item", input);
    for (const category of result.menu.categories) {
      const item = category.items.find((entry: { id: string }) => entry.id === input.itemId);
      if (item) return item;
    }
    throw new Error("Updated menu item was not returned.");
  },
  async reorderCategories(orderedCategoryIds) {
    await mutate("reorder_categories", { orderedCategoryIds });
  },
  async reorderMenuItemsInCategory(categoryId, orderedItemIds) {
    await mutate("reorder_menu_items", { categoryId, orderedItemIds });
  },
  async moveMenuItem(itemId, destinationCategoryId) {
    const result = await mutate("move_menu_item", { itemId, destinationCategoryId });
    for (const category of result.menu.categories) {
      const item = category.items.find((entry: { id: string }) => entry.id === itemId);
      if (item) return item;
    }
    throw new Error("Moved menu item was not returned.");
  },
  async activateMenuItem(itemId) {
    const result = await mutate("activate_menu_item", { itemId });
    for (const category of result.menu.categories) {
      const item = category.items.find((entry: { id: string }) => entry.id === itemId);
      if (item) return item;
    }
    throw new Error("Activated menu item was not returned.");
  },
  async deactivateMenuItem(itemId) {
    const result = await mutate("deactivate_menu_item", { itemId });
    for (const category of result.menu.categories) {
      const item = category.items.find((entry: { id: string }) => entry.id === itemId);
      if (item) return item;
    }
    throw new Error("Deactivated menu item was not returned.");
  }
};
