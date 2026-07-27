/**
 * Purpose: Presents local source selection, checklist evidence, and readable outcomes.
 * Responsibilities:
 * - Keep selected names in component memory while worker results enter the workspace.
 * Boundaries:
 * - Contains no HTTP, persistence, tax rules, credentials, or original source storage.
 */
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  signal,
} from '@angular/core';
import { RouterLink } from '@angular/router';
import { TranslocoDirective } from '@jsverse/transloco';
import { BrowserFileIntakeService } from '../../../core/intake/browser-file-intake.service';
import { IntakeError } from '../../../core/intake/intake-error';
import { DocumentRole } from '../../../domain/canonical-model';
import { WorkspaceIntakeService } from '../../../core/intake/workspace-intake.service';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';
import { canTransition } from '../../../core/workspace/workspace-state-machine';

interface LocalFileSummary {
  readonly selectedName: string;
  readonly documentHash: string | null;
  readonly role: DocumentRole | null;
  readonly formatId: string | null;
  readonly recordCount: number;
  readonly eventCount: number;
  readonly unsupportedCount: number;
  readonly state: 'processing' | 'accepted' | 'duplicate' | 'blocked';
  readonly messageCode: string;
}

@Component({
  selector: 'ddm-intake-page',
  imports: [RouterLink, TranslocoDirective],
  templateUrl: './intake-page.component.html',
  styleUrl: './intake-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class IntakePageComponent {
  protected readonly store = inject(SessionWorkspaceStore);
  private readonly browserIntake = inject(BrowserFileIntakeService);
  private readonly workspaceIntake = inject(WorkspaceIntakeService);

  protected readonly busy = signal(false);
  protected readonly summaries = signal<readonly LocalFileSummary[]>([]);
  protected readonly checklist = computed(() => this.workspaceIntake.checklist());
  protected readonly unsupported = computed(
    () =>
      this.store.workspace()?.rawRecords.filter(
        (record) => record.status === 'unsupported',
      ) ?? [],
  );
  protected readonly canSelect = computed(() => {
    const state = this.store.workspace()?.state;
    return state !== undefined && canTransition(state, 'selecting_files');
  });

  protected async selectFiles(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const files = [...(input.files ?? [])];
    input.value = '';
    if (files.length === 0 || this.busy() || !this.canSelect()) {
      return;
    }
    this.busy.set(true);
    for (const file of files) {
      await this.processOne(file);
    }
    this.busy.set(false);
  }

  protected unsupportedMessage(code: string): string {
    switch (code) {
      case 'IBKR_CORPORATE_ACTION_UNSUPPORTED':
        return 'intake.unsupportedCorporateAction';
      case 'IBKR_REQUIRED_FIELD_INVALID':
        return 'intake.unsupportedRequiredField';
      default:
        return 'intake.unsupportedRecordType';
    }
  }

  private async processOne(file: File): Promise<void> {
    const index = this.appendSummary(file.name);
    try {
      this.store.transition('selecting_files', 'local_source_selected');
      this.store.transition('parsing', 'worker_started');
      const outcome = await this.browserIntake.process(file);
      this.store.transition('normalizing', outcome.formatId);
      const merged = this.workspaceIntake.accept(outcome);
      if (merged.duplicateDocument) {
        this.finishDuplicate();
      }
      this.replaceSummary(index, {
        selectedName: file.name,
        documentHash: outcome.document.contentSha256,
        role: outcome.role,
        formatId: outcome.formatId,
        recordCount: outcome.records.length,
        eventCount: outcome.events.length,
        unsupportedCount: outcome.unsupportedRecords.length,
        state: merged.duplicateDocument ? 'duplicate' : 'accepted',
        messageCode: merged.duplicateDocument
          ? 'intake.statusDuplicate'
          : 'intake.statusAccepted',
      });
    } catch (error) {
      this.returnToDocumentState();
      this.replaceSummary(index, blockedSummary(file.name, error));
    }
  }

  private appendSummary(selectedName: string): number {
    const index = this.summaries().length;
    this.summaries.update((current) => [
      ...current,
      {
        selectedName,
        documentHash: null,
        role: null,
        formatId: null,
        recordCount: 0,
        eventCount: 0,
        unsupportedCount: 0,
        state: 'processing',
        messageCode: 'intake.statusProcessing',
      },
    ]);
    return index;
  }

  private replaceSummary(index: number, summary: LocalFileSummary): void {
    this.summaries.update((current) =>
      current.map((item, itemIndex) => (itemIndex === index ? summary : item)),
    );
  }

  private returnToDocumentState(): void {
    const state = this.store.workspace()?.state;
    if (state === 'parsing' || state === 'selecting_files') {
      this.store.transition('needs_documents', 'source_rejected');
    }
  }

  private finishDuplicate(): void {
    const complete = this.workspaceIntake
      .checklist()
      .filter((item) => item.required)
      .every((item) => item.present);
    this.store.transition(
      complete ? 'needs_review' : 'needs_documents',
      'duplicate_source_ignored',
    );
  }
}

function blockedSummary(selectedName: string, error: unknown): LocalFileSummary {
  const code = error instanceof IntakeError ? error.code : 'UNKNOWN';
  return {
    selectedName,
    documentHash: null,
    role: null,
    formatId: null,
    recordCount: 0,
    eventCount: 0,
    unsupportedCount: 0,
    state: 'blocked',
    messageCode: errorMessage(code),
  };
}

function errorMessage(code: string): string {
  if (code === 'FILE_EXTENSION_UNSUPPORTED') {
    return 'intake.errorExtension';
  }
  if (['FILE_MEDIA_TYPE_MISMATCH', 'FILE_MAGIC_MISMATCH'].includes(code)) {
    return 'intake.errorType';
  }
  if (code === 'FILE_SIZE_LIMIT') {
    return 'intake.errorSize';
  }
  if (code === 'PDF_CONTROL_ONLY_NOT_SUPPORTED') {
    return 'intake.errorPdf';
  }
  if (code === 'ZIP_SAFE_BUT_EXTRACTION_NOT_SUPPORTED') {
    return 'intake.errorZipUnsupported';
  }
  if (code.startsWith('ZIP_')) {
    return 'intake.errorUnsafeArchive';
  }
  if (code.startsWith('XML_')) {
    return 'intake.errorUnsafeXml';
  }
  if (code === 'UNSUPPORTED_SOURCE_FORMAT') {
    return 'intake.errorFormat';
  }
  if (code.startsWith('WORKER_')) {
    return 'intake.errorWorker';
  }
  return 'intake.errorInvalid';
}
