import { ChangeDetectionStrategy, Component, computed, input, linkedSignal } from '@angular/core';
import { UiIcon } from 'ic-angular-uikit';
import { KINDS, Kind } from '../core/kinds';

/** Couverture d'un objet ; sans image, une jaquette à la couleur de la famille avec le titre. */
@Component({
  selector: 'app-cover',
  imports: [UiIcon],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    @if (src() && state() !== 'failed') {
      <img [class.waiting]="state() === 'loading'" [src]="src()" [alt]="alt()" loading="lazy" decoding="async" (load)="state.set('loaded')" (error)="state.set('failed')" />
    }
    @if (!src() || state() !== 'loaded') {
      <span class="jacket" [style.aspect-ratio]="info().ratio" [style.background]="'var(--kind-' + kind() + ')'">
        <ui-icon [name]="info().icon" size="1.5rem" />
        <span class="name" aria-hidden="true">{{ title() }}</span>
      </span>
    }
  `,
  styles: `
    :host { position: relative; display: grid; grid-template-rows: minmax(0, 1fr); justify-items: center; align-items: end; min-width: 0; min-height: 0; container-type: inline-size; }
    img { display: block; max-width: 100%; max-height: var(--cover-max, 100%); object-fit: contain; border-radius: 3px; box-shadow: var(--ui-shadow-md); }
    .waiting { position: absolute; width: 1px; height: 1px; opacity: 0; }
    .jacket { display: flex; flex-direction: column; justify-content: space-between; gap: var(--ui-space-2); width: 100%; max-height: var(--cover-max, 100%); padding: var(--ui-space-2); overflow: hidden; color: #fff; border-radius: 3px; box-shadow: var(--ui-shadow-md), inset 5px 0 0 rgb(0 0 0 / 0.22); padding-inline-start: 0.8rem; }
    .name { display: -webkit-box; overflow: hidden; -webkit-box-orient: vertical; -webkit-line-clamp: 4; font-family: var(--app-font-title); font-size: 0.85rem; font-weight: 700; line-height: 1.15; text-align: start; }
    @container (max-width: 5rem) { .name { display: none; } }
  `,
})
export class Cover {
  readonly kind = input.required<Kind>();
  readonly title = input.required<string>();
  readonly photoId = input<string | null>(null);
  /** Couverture proposée par une source en ligne, relayée par notre API. */
  readonly remoteUrl = input<string | null>(null);
  readonly size = input<'thumb' | 'full'>('thumb');
  readonly alt = input('');

  protected readonly info = computed(() => KINDS[this.kind()]);
  // Adresses relatives : suivent <base href> (aperçu sous /proxy/…).
  protected readonly src = computed(() => {
    const id = this.photoId();
    const url = this.remoteUrl();
    if (id) return `api/photos/${encodeURIComponent(id)}/${this.size()}`;
    return url ? `api/lookup/cover?url=${encodeURIComponent(url)}` : null;
  });
  protected readonly state = linkedSignal<string | null, 'loading' | 'loaded' | 'failed'>({ source: this.src, computation: () => 'loading' });
}
