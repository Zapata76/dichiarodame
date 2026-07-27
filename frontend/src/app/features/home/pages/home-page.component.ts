/**
 * Purpose: Presents the unauthenticated Community Local starting actions.
 * Responsibilities:
 * - Explain volatile-session privacy and report local runtime availability.
 * - Keep unsupported workflow actions visibly unavailable.
 * Boundaries:
 * - Must not access HttpClient, browser persistence, cookies, or local files.
 */
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import {
  ChangeDetectionStrategy,
  Component,
  DestroyRef,
  OnInit,
  inject,
  signal,
} from '@angular/core';
import { Router, RouterLink } from '@angular/router';
import { TranslocoDirective } from '@jsverse/transloco';
import { RuntimeApiService } from '../../../core/runtime/runtime-api.service';
import { RuntimeInfo } from '../../../core/runtime/runtime-info';

type RuntimeState = 'loading' | 'ready' | 'unavailable';

@Component({
  selector: 'ddm-home-page',
  imports: [RouterLink, TranslocoDirective],
  templateUrl: './home-page.component.html',
  styleUrl: './home-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class HomePageComponent implements OnInit {
  private readonly api = inject(RuntimeApiService);
  private readonly destroyRef = inject(DestroyRef);
  private readonly router = inject(Router);

  protected readonly runtime = signal<RuntimeInfo | null>(null);
  protected readonly runtimeState = signal<RuntimeState>('loading');

  ngOnInit(): void {
    this.api
      .getRuntime()
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (runtime) => this.handleRuntime(runtime),
        error: () => this.handleRuntimeError(),
      });
  }

  private handleRuntime(runtime: RuntimeInfo): void {
    if (!runtime.localOnly) {
      void this.router.navigate(['/runtime-not-local']);
      return;
    }
    this.runtime.set(runtime);
    this.runtimeState.set('ready');
  }

  private handleRuntimeError(): void {
    this.runtimeState.set('unavailable');
  }
}
