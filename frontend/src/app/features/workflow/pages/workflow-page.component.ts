/**
 * Purpose: Presents the complete local workflow as an evidence-driven guided checklist.
 * Boundaries:
 * - Contains no HTTP, persistence, parsing, tax calculation, or export implementation.
 */
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
} from '@angular/core';
import { RouterLink } from '@angular/router';
import { TranslocoDirective } from '@jsverse/transloco';
import { WorkspaceReadinessService } from '../../../core/export/workspace-readiness.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';

@Component({
  selector: 'ddm-workflow-page',
  imports: [RouterLink, TranslocoDirective],
  templateUrl: './workflow-page.component.html',
  styleUrl: './workflow-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class WorkflowPageComponent {
  protected readonly store = inject(SessionWorkspaceStore);
  private readonly evaluator = inject(WorkspaceReadinessService);

  protected readonly readiness = computed(() => {
    const workspace = this.store.workspace();
    return workspace === null ? null : this.evaluator.evaluate(workspace);
  });
}
