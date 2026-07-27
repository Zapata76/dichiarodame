/**
 * Purpose: Bootstraps the local-only Angular application.
 * Boundaries:
 * - Must not register a service worker or initialize persistent browser storage.
 * - Must not load runtime resources from third-party origins.
 */
import { bootstrapApplication } from '@angular/platform-browser';
import { appConfig } from './app/app.config';
import { App } from './app/app';

bootstrapApplication(App, appConfig)
  .catch((err) => console.error(err));
