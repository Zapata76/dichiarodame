/**
 * Purpose: Presents creation, encrypted continuity, verification, and safe clearing controls.
 * Responsibilities:
 * - Keep passphrases in component fields only for the duration of one user operation.
 * Boundaries:
 * - Contains no HttpClient, browser persistence, broker parsing, or tax calculations.
 */
import {
  ChangeDetectionStrategy,
  Component,
  inject,
  signal,
} from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { TranslocoDirective } from '@jsverse/transloco';
import {
  PortableWorkspaceService,
  VerifiedCaseSummary,
  downloadPortableArtifact,
} from '../../../core/portable/portable-workspace.service';
import { PortableFileError } from '../../../core/portable/portable-file-error';
import { SessionWorkspaceStore } from '../../../core/workspace/session-workspace.store';

@Component({
  selector: 'ddm-workspace-page',
  imports: [FormsModule, RouterLink, TranslocoDirective],
  templateUrl: './workspace-page.component.html',
  styleUrl: './workspace-page.component.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class WorkspacePageComponent {
  protected readonly store = inject(SessionWorkspaceStore);
  private readonly portable = inject(PortableWorkspaceService);

  protected taxYear = '2025';
  protected formYear = '2026';
  protected ruleSetVersion = 'it-2025-pf2026.0.4.0';
  protected broker = 'ibkr';
  protected passphrase = '';
  protected passphraseConfirmation = '';
  protected clearExportConfirmed = false;
  protected readonly busy = signal(false);
  protected readonly clearRequested = signal(false);
  protected readonly statusKey = signal<string | null>(null);
  protected readonly lastArtifactHash = signal<string | null>(null);
  protected readonly verified = signal<VerifiedCaseSummary | null>(null);

  protected createWorkspace(): void {
    try {
      if (this.broker !== 'ibkr') {
        throw new Error('Unsupported broker.');
      }
      this.store.create({
        taxYear: this.taxYear,
        formYear: this.formYear,
        ruleSetVersion: this.ruleSetVersion,
      });
      this.statusKey.set('workspace.statusCreated');
    } catch {
      this.statusKey.set('workspace.errorMetadata');
    }
  }

  protected async exportEncrypted(): Promise<void> {
    if (this.passphrase !== this.passphraseConfirmation) {
      this.statusKey.set('workspace.errorPassphraseMismatch');
      return;
    }
    await this.run(async () => {
      const artifact = await this.portable.exportEncryptedCase(this.passphrase);
      downloadPortableArtifact(artifact);
      this.lastArtifactHash.set(artifact.contentSha256);
      this.statusKey.set('workspace.statusExported');
      this.resetPassphrases();
    });
  }

  protected async exportClear(): Promise<void> {
    await this.run(async () => {
      const artifact = await this.portable.exportClearCase(
        this.clearExportConfirmed,
      );
      downloadPortableArtifact(artifact);
      this.lastArtifactHash.set(artifact.contentSha256);
      this.statusKey.set('workspace.statusClearExported');
      this.clearExportConfirmed = false;
    });
  }

  protected async importSelected(event: Event): Promise<void> {
    await this.withSelectedFile(event, async (bytes) => {
      await this.portable.importCase(bytes, this.passphrase);
      this.statusKey.set('workspace.statusImported');
      this.verified.set(null);
      this.resetPassphrases();
    });
  }

  protected async verifySelected(event: Event): Promise<void> {
    await this.withSelectedFile(event, async (bytes) => {
      this.verified.set(await this.portable.verifyCase(bytes, this.passphrase));
      this.statusKey.set('workspace.statusVerified');
      this.resetPassphrases();
    });
  }

  protected requestClear(): void {
    if (this.store.dirty()) {
      this.clearRequested.set(true);
      return;
    }
    this.confirmClear();
  }

  protected confirmClear(): void {
    this.store.clear();
    this.clearRequested.set(false);
    this.lastArtifactHash.set(null);
    this.verified.set(null);
    this.resetPassphrases();
    this.statusKey.set('workspace.statusCleared');
  }

  protected cancelClear(): void {
    this.clearRequested.set(false);
    this.statusKey.set('workspace.statusClearCancelled');
  }

  private async withSelectedFile(
    event: Event,
    operation: (bytes: Uint8Array) => Promise<void>,
  ): Promise<void> {
    const input = event.target as HTMLInputElement;
    const selected = input.files?.item(0);
    if (selected === null || selected === undefined) {
      return;
    }
    await this.run(async () => {
      const bytes = new Uint8Array(await selected.arrayBuffer());
      await operation(bytes);
      input.value = '';
    });
  }

  private async run(operation: () => Promise<void>): Promise<void> {
    if (this.busy()) {
      return;
    }
    this.busy.set(true);
    try {
      await operation();
    } catch (error) {
      this.statusKey.set(errorKey(error));
    } finally {
      this.busy.set(false);
    }
  }

  private resetPassphrases(): void {
    this.passphrase = '';
    this.passphraseConfirmation = '';
  }
}

function errorKey(error: unknown): string {
  if (!(error instanceof PortableFileError)) {
    return 'workspace.errorGeneric';
  }
  switch (error.code) {
    case 'WRONG_PASSPHRASE_OR_CORRUPT':
      return 'workspace.errorWrongPassphrase';
    case 'FUTURE_VERSION':
      return 'workspace.errorFutureVersion';
    case 'PASSPHRASE_TOO_SHORT':
      return 'workspace.errorPassphraseShort';
    default:
      return 'workspace.errorInvalidFile';
  }
}
