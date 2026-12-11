'use client';
import { useSession } from './session';

/** Permission prefix -> the part of the product it belongs to (the super admin can switch parts off). */
const MODULE: Record<string, string> = { dashboard: 'dashboard', sales: 'sales', returns: 'sales', purchases: 'purchases', inventory: 'inventory', transfers: 'transfers', accounts: 'accounts', expenses: 'expenses' };

export function useCan() {
  const perms = useSession((s) => s.user?.permissions);
  const off = useSession((s) => s.user?.modules_off);
  const loggedIn = useSession((s) => !!s.user);
  return (p: string) => {
    const mod = MODULE[p.split('.')[0]];
    if (mod && off?.includes(mod)) return false;
    return loggedIn && (!perms ? false : perms.includes('*') || perms.includes(p) ||
      (p.endsWith('.view') && perms.some((x) => x.startsWith(p.slice(0, -4)))));
  };
}
