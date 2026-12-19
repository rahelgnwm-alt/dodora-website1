import { ApplicationConfig, inject, provideAppInitializer, provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideRouter, withComponentInputBinding, withInMemoryScrolling, withViewTransitions } from '@angular/router';
import { routes } from './app.routes';
import { AuthService } from './data/auth.service';
import { CartService } from './data/cart.service';
import { CatalogService } from './data/catalog.service';
import { SiteConfigService } from './data/site-config.service';
import { readEnv } from './motion/env';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideAppInitializer(async () => {
      const auth = inject(AuthService);
      const catalog = inject(CatalogService);
      const siteConfig = inject(SiteConfigService);
      const cart = inject(CartService);
      await Promise.all([auth.init(), catalog.load(), siteConfig.load(), cart.load()]).catch(() => undefined);
    }),
    provideRouter(
      routes,
      withComponentInputBinding(),
      // Browser history + scroll restoration + in-page anchors (#rutinitas) keep native behaviour.
      withInMemoryScrolling({ scrollPositionRestoration: 'enabled', anchorScrolling: 'enabled' }),
      // Native View Transitions with progressive enhancement: unsupported browsers just navigate.
      withViewTransitions({
        skipInitialTransition: true,
        onViewTransitionCreated: ({ transition }) => {
          if (readEnv().reduced) transition.skipTransition();
        },
      }),
    ),
  ],
};
