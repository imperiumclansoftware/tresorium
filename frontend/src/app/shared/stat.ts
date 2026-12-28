import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';

/** Un indicateur : libellé, valeur, et barre de progression facultative (0 à 1). */
@Component({
  selector: 'app-stat',
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <span class="label">{{ label() }}</span>
    <strong class="num" [class.bad]="tone() === 'bad'" [class.good]="tone() === 'good'">{{ value() }}</strong>
    @if (progress() !== null) {
      <span class="bar" role="img" [attr.aria-label]="'Progression : ' + percent() + ' %'"><span [style.width.%]="percent()"></span></span>
    }
    @if (hint()) { <span class="small muted">{{ hint() }}</span> }
  `,
  styles: `
    :host { display: grid; align-content: start; gap: var(--ui-space-1); padding: var(--ui-space-3) var(--ui-space-4); background: var(--ui-color-surface); border: 1px solid var(--ui-color-border); border-radius: var(--ui-radius-lg); }
    .label { color: var(--ui-color-text-muted); font-size: var(--ui-font-size-sm); }
    .num { font-size: 1.45rem; font-weight: 650; }
    .bad { color: var(--ui-color-danger-text); }
    .good { color: var(--ui-color-success-text); }
      .bar { display: block; height: 0.5rem; overflow: hidden; background: var(--ui-color-surface-sunken); border-radius: var(--ui-radius-full); }
    .bar span { display: block; height: 100%; background: var(--ui-color-primary); border-radius: inherit; }
  `,
})
export class Stat {
  readonly label = input.required<string>();
  readonly value = input.required<string | number | null>();
  readonly progress = input<number | null>(null);
  readonly hint = input<string>('');
  readonly tone = input<'good' | 'bad' | null>(null);

  protected readonly percent = computed(() => Math.round(Math.min(1, Math.max(0, this.progress() ?? 0)) * 100));
}
