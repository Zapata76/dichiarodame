/**
 * Purpose: Blocks use when the PHP runtime reports a non-local configuration.
 * Boundaries:
 * - Provides guidance only and cannot bypass the backend local-mode guard.
 */
import { ChangeDetectionStrategy, Component } from '@angular/core';
import { TranslocoDirective } from '@jsverse/transloco';

@Component({
  selector: 'ddm-runtime-not-local-page',
  imports: [TranslocoDirective],
  templateUrl: './runtime-not-local-page.component.html',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class RuntimeNotLocalPageComponent {}
