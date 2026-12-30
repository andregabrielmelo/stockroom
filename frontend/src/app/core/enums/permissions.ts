/**
 * API permissions, granted by the user's roles. Mirrors the backend's app\domain\users\Permission.
 * The UI uses these only to show or hide actions; the API enforces every one of them itself.
 */
export const Permission = {
  UsersRead: 'users:read',
  UsersWrite: 'users:write',
  CategoriesRead: 'categories:read',
  CategoriesWrite: 'categories:write',
  ProductsRead: 'products:read',
  ProductsWrite: 'products:write',
  CustomersRead: 'customers:read',
  CustomersWrite: 'customers:write',
  StockRead: 'stock:read',
  StockWrite: 'stock:write',
  OrdersRead: 'orders:read',
  OrdersWrite: 'orders:write',
  DashboardRead: 'dashboard:read',
} as const;

export type Permission = (typeof Permission)[keyof typeof Permission];
