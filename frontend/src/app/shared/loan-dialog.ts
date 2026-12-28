import { ChangeDetectionStrategy, Component, computed, effect, inject, input, output, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { UiButton, UiDialog, UiDialogFooter, UiTextField } from 'ic-angular-uikit';
import { CollectionApi } from '../core/collection-api';
import { today } from '../core/format';
import { Item } from '../core/models';
import { Notifier } from '../core/notifier';

@Component({
  selector: 'app-loan-dialog',
  imports: [ReactiveFormsModule, UiButton, UiDialog, UiDialogFooter, UiTextField],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <ui-dialog size="sm" [title]="title()" [open]="open()" (closed)="done.emit(null)">
      <form id="loan" class="stack" [formGroup]="form" (ngSubmit)="save()">
        <ui-text-field label="Prêté à" autocomplete="off" formControlName="borrower" />
        <div class="fields">
          <ui-text-field label="Le" type="date" formControlName="lentOn" />
          <ui-text-field label="Retour prévu" type="date" hint="Facultatif" formControlName="dueOn" />
        </div>
      </form>
      <div uiDialogFooter><button type="submit" form="loan" uiButton [loading]="pending()">Enregistrer le prêt</button></div>
    </ui-dialog>
  `,
})
export class LoanDialog {
  private readonly api = inject(CollectionApi);
  private readonly notifier = inject(Notifier);
  readonly item = input.required<Item>();
  readonly open = input(false);
  /** Fiche à jour, ou null si la fenêtre est fermée sans prêt. */
  readonly done = output<Item | null>();

  protected readonly title = computed(() => `Prêter « ${this.item().title} »`);
  protected readonly pending = signal(false);
  protected readonly form = inject(FormBuilder).nonNullable.group({ borrower: ['', Validators.required], lentOn: [today(), Validators.required], dueOn: [''] });

  constructor() {
    effect(() => {
      if (this.open()) this.form.reset({ borrower: '', lentOn: today(), dueOn: '' });
    });
  }

  protected save(): void {
    this.form.markAllAsTouched();
    if (this.form.invalid) return;
    const { borrower, lentOn, dueOn } = this.form.getRawValue();
    this.pending.set(true);
    this.api.lend(this.item().id, { borrower, lentOn, dueOn: dueOn || null }).subscribe({
      next: (item) => {
        this.pending.set(false);
        this.done.emit(item);
      },
      error: (e: unknown) => {
        this.pending.set(false);
        this.notifier.error(e);
      },
    });
  }
}
