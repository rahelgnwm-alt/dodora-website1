import { Injectable, computed, effect, inject, signal } from '@angular/core';
import { apiRequest } from './api-client';
import { AuthService } from './auth.service';
import type { CartLine } from './product.model';
import { ToastService } from './toast.service';

export type OrderStatus = 'confirmed' | 'processing' | 'shipped' | 'delivered' | 'cancelled';

export interface TrackingEvent {
  status: OrderStatus;
  title: string;
  note: string;
  timestamp: string;
}

export interface Order {
  id: string;
  customerEmail: string;
  customerName: string;
  phone: string;
  address: string;
  notes?: string;
  createdAt: string;
  items: CartLine[];
  subtotal: number;
  shippingCost: number;
  total: number;
  courier: string;
  paymentMethod: string;
  trackingNumber: string;
  status: OrderStatus;
  timeline: TrackingEvent[];
}

export const ORDER_STATUS_LABEL: Record<OrderStatus, string> = {
  confirmed: 'Pesanan Dikonfirmasi',
  processing: 'Sedang Dikemas',
  shipped: 'Dalam Pengiriman',
  delivered: 'Pesanan Selesai',
  cancelled: 'Dibatalkan',
};

export const TRACKING_STEPS: readonly { key: Exclude<OrderStatus, 'cancelled'>; label: string }[] = [
  { key: 'confirmed', label: 'Dikonfirmasi' },
  { key: 'processing', label: 'Dikemas' },
  { key: 'shipped', label: 'Dikirim' },
  { key: 'delivered', label: 'Diterima' },
];

@Injectable({ providedIn: 'root' })
export class OrderService {
  private readonly toast = inject(ToastService);
  private readonly auth = inject(AuthService);

  readonly orders = signal<Order[]>([]);

  readonly totalRevenue = computed(() =>
    this.orders()
      .filter((o) => o.status !== 'cancelled')
      .reduce((sum, o) => sum + o.total, 0),
  );

  constructor() {
    // Automatically reload orders from MySQL whenever the logged-in user changes
    effect(() => {
      const u = this.auth.user();
      if (u) {
        void this.load();
      } else {
        this.orders.set([]);
      }
    });
  }

  async load(): Promise<void> {
    const res = await apiRequest<{ ok: boolean; orders?: Order[] }>('orders');
    if (res.ok && Array.isArray(res.data?.orders)) {
      this.orders.set(res.data.orders);
    }
  }

  forCustomer(email: string): Order[] {
    const clean = email.trim().toLowerCase();
    return this.orders().filter((o) => o.customerEmail.toLowerCase() === clean);
  }

  byId(id: string): Order | undefined {
    const clean = id.trim().toUpperCase();
    return this.orders().find((o) => o.id.toUpperCase() === clean || o.trackingNumber.toUpperCase() === clean);
  }

  async placeOrder(input: {
    customerEmail: string;
    customerName: string;
    phone: string;
    address: string;
    notes?: string;
    courier: string;
    shippingCost: number;
    paymentMethod: string;
    items: CartLine[];
  }): Promise<Order | null> {
    const res = await apiRequest<{ ok: boolean; order?: Order; message?: string }>('orders', {
      method: 'POST',
      body: input,
    });
    if (!res.ok || !res.data?.order) {
      this.toast.error(res.message ?? 'Gagal menyimpan pesanan ke database.');
      return null;
    }
    const created = res.data.order;
    this.orders.set([created, ...this.orders()]);
    this.toast.success(`Pesanan ${created.id} berhasil dibuat!`);
    return created;
  }

  async updateOrderStatus(orderId: string, status: OrderStatus, trackingNumber?: string, customNote?: string) {
    const res = await apiRequest<{ ok: boolean; orders?: Order[]; message?: string }>('orders/status', {
      method: 'PATCH',
      body: { orderId, status, trackingNumber, customNote },
    });
    if (!res.ok) {
      this.toast.error(res.message ?? 'Gagal memperbarui status pesanan.');
      return;
    }
    if (Array.isArray(res.data?.orders)) {
      this.orders.set(res.data.orders);
    }
    this.toast.success(`Status pesanan ${orderId} diperbarui ke ${ORDER_STATUS_LABEL[status]}.`);
  }

  async confirmReceivedByCustomer(orderId: string) {
    await this.updateOrderStatus(orderId, 'delivered', undefined, 'Dikonfirmasi diterima langsung oleh pelanggan.');
  }

  stepIndex(status: OrderStatus): number {
    if (status === 'cancelled') return -1;
    return TRACKING_STEPS.findIndex((s) => s.key === status);
  }
}
