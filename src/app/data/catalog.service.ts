import { Injectable, inject, signal } from '@angular/core';
import { apiRequest } from './api-client';
import type { Category, Product, RoutineStep, Variant } from './product.model';
import { ToastService } from './toast.service';

export const STORE_URL = 'https://dodoraofficial.com';

export interface ProductDraft {
  id?: string;
  name: string;
  tagline: string;
  fullTitle?: string;
  category: Category;
  step: RoutineStep;
  description: string[];
  netto: string[];
  bpom: string[];
  variants: Variant[];
  images: string[];
}

@Injectable({ providedIn: 'root' })
export class CatalogService {
  private readonly toast = inject(ToastService);

  readonly products = signal<Product[]>([]);

  /** Reactive getter: any `computed()` reading `catalog.all` tracks `products()` automatically. */
  get all(): readonly Product[] {
    return this.products();
  }

  async load(): Promise<void> {
    const res = await apiRequest<{ ok: boolean; products?: Product[] }>('products');
    if (res.ok && Array.isArray(res.data?.products)) {
      this.products.set(res.data.products);
    }
  }

  byHandle(handle: string): Product | undefined {
    return this.products().find((p) => p.handle === handle);
  }
  byCategory(cat: Category | 'all'): Product[] {
    const list = this.products();
    return cat === 'all' ? [...list] : list.filter((p) => p.category === cat);
  }
  singles(): Product[] {
    return this.products().filter((p) => p.category !== 'bundle');
  }
  bundles(): Product[] {
    return this.products().filter((p) => p.category === 'bundle');
  }
  forStep(step: RoutineStep): Product[] {
    return this.products().filter((p) => p.step === step);
  }
  related(p: Product, n = 3): Product[] {
    const list = this.products();
    return list
      .filter((x) => x.id !== p.id && x.category === p.category)
      .concat(list.filter((x) => x.id !== p.id && x.category !== p.category))
      .slice(0, n);
  }
  search(q: string): Product[] {
    const t = q.trim().toLowerCase();
    if (!t) return [];
    return this.products()
      .filter((p) => (p.name + ' ' + p.tagline + ' ' + p.fullTitle).toLowerCase().includes(t))
      .slice(0, 6);
  }

  async saveProduct(draft: ProductDraft): Promise<Product | null> {
    const isEdit = Boolean(draft.id);
    const res = await apiRequest<{ ok: boolean; product?: Product; products?: Product[]; message?: string }>('products', {
      method: 'POST',
      body: draft,
    });
    if (!res.ok || !res.data?.product) {
      this.toast.error(res.message ?? 'Gagal menyimpan produk ke database.');
      return null;
    }
    if (Array.isArray(res.data.products)) {
      this.products.set(res.data.products);
    }
    const saved = res.data.product;
    this.toast.success(isEdit ? `Produk "${saved.name}" berhasil diperbarui.` : `Produk "${saved.name}" berhasil ditambahkan.`);
    return saved;
  }

  async deleteProduct(id: string) {
    const target = this.products().find((p) => p.id === id);
    const res = await apiRequest<{ ok: boolean; products?: Product[]; message?: string }>(`products?id=${encodeURIComponent(id)}`, {
      method: 'DELETE',
    });
    if (!res.ok) {
      this.toast.error(res.message ?? 'Gagal menghapus produk dari database.');
      return;
    }
    if (Array.isArray(res.data?.products)) {
      this.products.set(res.data.products);
    }
    if (target) this.toast.success(`Produk "${target.name}" dihapus.`);
  }

  async resetCatalog() {
    const res = await apiRequest<{ ok: boolean; products?: Product[]; message?: string }>('products/reset', {
      method: 'POST',
    });
    if (!res.ok) {
      this.toast.error(res.message ?? 'Gagal mereset katalog.');
      return;
    }
    if (Array.isArray(res.data?.products)) {
      this.products.set(res.data.products);
    }
    this.toast.success('Katalog produk dikembalikan ke bawaan DODORA.');
  }
}
