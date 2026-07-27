/**
 * Purpose: Declares the public routes of the local Community application.
 * Boundaries:
 * - Authentication, account, payment, and hosted routes are forbidden.
 */
import { Routes } from '@angular/router';
import { HomePageComponent } from './features/home/pages/home-page.component';
import { IntakePageComponent } from './features/intake/pages/intake-page.component';
import { ReconciliationPageComponent } from './features/reconciliation/pages/reconciliation-page.component';
import { ReferenceDataPageComponent } from './features/reference-data/pages/reference-data-page.component';
import { RuntimeNotLocalPageComponent } from './features/runtime/pages/runtime-not-local-page.component';
import { RmPageComponent } from './features/tax/pages/rm-page.component';
import { RwPageComponent } from './features/tax/pages/rw-page.component';
import { RtPageComponent } from './features/tax/pages/rt-page.component';
import { WorkspacePageComponent } from './features/workspace/pages/workspace-page.component';

export const routes: Routes = [
  {
    path: '',
    component: HomePageComponent,
    title: 'Dichiaro da me',
  },
  {
    path: 'workspace',
    component: WorkspacePageComponent,
    title: 'Workspace locale',
  },
  {
    path: 'workflow',
    loadComponent: () =>
      import('./features/workflow/pages/workflow-page.component').then(
        (module) => module.WorkflowPageComponent,
      ),
    title: 'Percorso guidato',
  },
  {
    path: 'intake',
    component: IntakePageComponent,
    title: 'Documenti locali',
  },
  {
    path: 'reconciliation',
    component: ReconciliationPageComponent,
    title: 'Riconciliazione',
  },
  {
    path: 'reference-data',
    component: ReferenceDataPageComponent,
    title: 'Cambi e regole',
  },
  {
    path: 'tax/rt',
    component: RtPageComponent,
    title: 'Quadro RT',
  },
  {
    path: 'tax/rm',
    component: RmPageComponent,
    title: 'Quadro RM',
  },
  {
    path: 'tax/rw',
    component: RwPageComponent,
    title: 'Quadro RW',
  },
  {
    path: 'export',
    loadComponent: () =>
      import('./features/export/pages/export-page.component').then(
        (module) => module.ExportPageComponent,
      ),
    title: 'Fascicolo ed export',
  },
  {
    path: 'runtime-not-local',
    component: RuntimeNotLocalPageComponent,
    title: 'Runtime non locale',
  },
  {
    path: '**',
    redirectTo: '',
  },
];
