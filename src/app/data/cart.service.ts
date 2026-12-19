import { Injectable, computed, inject, signal } from '@angular/core';
import { apiRequest } from './api-client';
import { STORE_URL } from './catalog.service';
import type { CartLine, Product, Variant } from './product.model';
import { ToastService } from './toast.service';

export const MAX_QTY = 20;

@Injectable({ providedIn: 'root' })
export class CartService {
  private readonly toast = inject(ToastService);

  readonly lines = signal<CartLine[]>([]);
  readonly drawerOpen = signal(false);
  /** Last added variant — drives the brief "added" confirmation state on buttons. */
  readonly lastAdded = signal<string | null>(null);

  readonly count = computed(() => this.lines().reduce((n, l) => n + l.qty, 0));
  readonly subtotal = computed(() => this.lines().reduce((n, l) => n + l.qty * l.price, 0));

  readonly checkoutUrl = computed(() => {
    const items = this.lines().map((l) => `${l.variantId}:${l.qty}`).join(',');
    return items ? `${STORE_URL}/cart/${items}` : `${STORE_URL}/cart`;
  });

  async load(): Promise<void> {
    const res = await apiRequest<{ ok: boolean; items?: CartLine[] }>('cart');
    if (res.ok && Array.isArray(res.data?.items)) {
      this.lines.set(res.data.items);
    }
  }

  /** Optimistic add: UI updates instantly and syncs to MySQL; rolls back on error. */
  add(product: Product, variant: Variant, qty = 1): boolean {
    if (!variant.available) {
      this.toast.error(`${product.name} (${variant.title}) sedang tidak tersedia.`);
      return false;
    }
    const prev = this.lines();
    const existing = prev.find((l) => l.variantId === variant.id);
    const nextQty = (existing?.qty ?? 0) + qty;
    if (nextQty > MAX_QTY) {
      this.toast.error(`Maksimal ${MAX_QTY} pcs per produk dalam satu pesanan.`);
      return false;
    }

    const line: CartLine = {
      variantId: variant.id,
      productId: product.id,
      handle: product.handle,
      name: product.name,
      variantTitle: variant.title,
      price: variant.price,
      qty,
      image: product.images[0],
    };

    const next = existing
      ? prev.map((l) => (l.variantId === variant.id ? { ...l, qty: nextQty } : l))
      : [...prev, line];

    this.lines.set(next);
    this.lastAdded.set(variant.id);
    setTimeout(() => this.lastAdded() === variant.id && this.lastAdded.set(null), 1600);
    this.toast.success(`${product.name} ditambahkan ke keranjang`);

    void apiRequest<{ ok: boolean; items?: CartLine[]; message?: string }>('cart/add', {
      method: 'POST',
      body: line,
    }).then((res) => {
      if (!res.ok) {
        this.lines.set(prev);
        this.toast.error(res.message ?? 'Keranjang gagal diperbarui di database.');
      } else if (Array.isArray(res.data?.items)) {
        this.lines.set(res.data.items);
      }
    });

    return true;
  }

  async setQty(variantId: string, qty: number) {
    if (qty <= 0) return this.remove(variantId);
    if (qty > MAX_QTY) {
      this.toast.error(`Maksimal ${MAX_QTY} pcs per produk.`);
      return;
    }
    const prev = this.lines();
    this.lines.set(prev.map((l) => (l.variantId === variantId ? { ...l, qty } : l)));
    const res = await apiRequest<{ ok: boolean; items?: CartLine[]; message?: string }>('cart/qty', {
      method: 'PUT',
      body: { variantId, qty },
    });
    if (!res.ok) {
      this.lines.set(prev);
      this.toast.error(res.message ?? 'Keranjang gagal diperbarui.');
    } else if (Array.isArray(res.data?.items)) {
      this.lines.set(res.data.items);
    }
  }

  async remove(variantId: string) {
    const prev = this.lines();
    this.lines.set(prev.filter((l) => l.variantId !== variantId));
    const res = await apiRequest<{ ok: boolean; items?: CartLine[]; message?: string }>(
      `cart/item?variantId=${encodeURIComponent(variantId)}`,
      { method: 'DELETE' },
    );
    if (!res.ok) {
      this.lines.set(prev);
      this.toast.error(res.message ?? 'Gagal menghapus item dari keranjang.');
    } else if (Array.isArray(res.data?.items)) {
      this.lines.set(res.data.items);
    }
  }

  async clear() {
    const prev = this.lines();
    this.lines.set([]);
    const res = await apiRequest<{ ok: boolean }>('cart', { method: 'DELETE' });
    if (!res.ok) {
      this.lines.set(prev);
    }
  }
}
