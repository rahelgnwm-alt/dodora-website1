import { Injectable, computed, inject, signal } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { apiRequest } from './api-client';
import { ToastService } from './toast.service';

export type UserRole = 'admin' | 'customer';

export interface SessionUser {
  id: string;
  name: string;
  email: string;
  role: UserRole;
  phone: string;
  address: string;
}

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly toast = inject(ToastService);
  private readonly router = inject(Router);

  readonly user = signal<SessionUser | null>(null);
  private readyPromise: Promise<void> | null = null;

  readonly isLoggedIn = computed(() => this.user() !== null);
  readonly isAdmin = computed(() => this.user()?.role === 'admin');
  readonly isCustomer = computed(() => this.user()?.role === 'customer');

  init(): Promise<void> {
    if (!this.readyPromise) {
      this.readyPromise = this.refreshSession();
    }
    return this.readyPromise;
  }

  whenReady(): Promise<void> {
    return this.init();
  }

  async refreshSession(): Promise<void> {
    const res = await apiRequest<{ ok: boolean; user: SessionUser | null }>('auth/me');
    if (res.ok && res.data) {
      this.user.set(res.data.user ?? null);
    }
  }

  async login(email: string, password: string): Promise<{ ok: boolean; role?: UserRole; message?: string }> {
    const res = await apiRequest<{ ok: boolean; user?: SessionUser; message?: string }>('auth/login', {
      method: 'POST',
      body: { email: email.trim().toLowerCase(), password },
    });
    if (!res.ok || !res.data?.user) {
      return { ok: false, message: res.message ?? 'Email atau kata sandi belum sesuai.' };
    }
    this.user.set(res.data.user);
    this.toast.success(`Selamat datang kembali, ${res.data.user.name}!`);
    return { ok: true, role: res.data.user.role };
  }

  async register(input: {
    name: string;
    email: string;
    password: string;
    phone: string;
    address: string;
  }): Promise<{ ok: boolean; message?: string }> {
    const cleanEmail = input.email.trim().toLowerCase();
    if (!input.name.trim() || !cleanEmail || input.password.length < 6) {
      return { ok: false, message: 'Lengkapi nama, email, dan kata sandi (minimal 6 karakter).' };
    }
    const res = await apiRequest<{ ok: boolean; user?: SessionUser; message?: string }>('auth/register', {
      method: 'POST',
      body: {
        name: input.name.trim(),
        email: cleanEmail,
        password: input.password,
        phone: input.phone.trim(),
        address: input.address.trim(),
      },
    });
    if (!res.ok || !res.data?.user) {
      return { ok: false, message: res.message ?? 'Pendaftaran belum berhasil.' };
    }
    this.user.set(res.data.user);
    this.toast.success(`Akun berhasil dibuat. Halo, ${res.data.user.name}!`);
    return { ok: true };
  }

  async updateProfile(patch: { name: string; phone: string; address: string }) {
    const cur = this.user();
    if (!cur) return;
    const res = await apiRequest<{ ok: boolean; user?: SessionUser; message?: string }>('auth/profile', {
      method: 'POST',
      body: {
        name: patch.name.trim() || cur.name,
        phone: patch.phone.trim(),
        address: patch.address.trim(),
      },
    });
    if (!res.ok || !res.data?.user) {
      this.toast.error(res.message ?? 'Gagal memperbarui profil.');
      return;
    }
    this.user.set(res.data.user);
    this.toast.success('Profil berhasil diperbarui.');
  }

  async logout(redirect = '/masuk') {
    await apiRequest<{ ok: boolean }>('auth/logout', { method: 'POST' });
    this.user.set(null);
    this.toast.success('Kamu telah keluar dari akun.');
    this.router.navigateByUrl(redirect);
  }
}

export const authGuard: CanActivateFn = async (_route, state) => {
  const auth = inject(AuthService);
  const router = inject(Router);
  await auth.whenReady();
  if (auth.isLoggedIn()) return true;
  return router.createUrlTree(['/masuk'], { queryParams: { redirect: state.url } });
};

export const adminGuard: CanActivateFn = async (_route, state) => {
  const auth = inject(AuthService);
  const router = inject(Router);
  await auth.whenReady();
  if (auth.isAdmin()) return true;
  if (auth.isLoggedIn()) return router.createUrlTree(['/akun']);
  return router.createUrlTree(['/masuk'], { queryParams: { redirect: state.url } });
};
