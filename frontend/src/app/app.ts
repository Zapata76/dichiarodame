/**
 * Purpose: Provides the root visual shell for the local Community edition.
 * Boundaries:
 * - Must not contain HTTP, persistence, authentication, or tax-domain logic.
 */
import {
  ChangeDetectionStrategy,
  Component,
  inject,
} from '@angular/core';
import { RouterOutlet } from '@angular/router';
import { TranslocoDirective } from '@jsverse/transloco';
import { BeforeUnloadService } from './core/workspace/before-unload.service';

@Component({
  selector: 'ddm-root',
  imports: [RouterOutlet, TranslocoDirective],
  templateUrl: './app.html',
  styleUrl: './app.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class App {
  constructor() {
    inject(BeforeUnloadService).start();
  }
}
