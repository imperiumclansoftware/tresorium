import { ChangeDetectionStrategy, Component, DestroyRef, ElementRef, afterNextRender, inject, signal, viewChild } from '@angular/core';
import { Router } from '@angular/router';
import { UiAlert, UiButton, UiIconButton, UiTextField } from 'ic-angular-uikit';
import { Observable, catchError, forkJoin, of } from 'rxjs';
import { AuthService } from '../../core/auth.service';
import { CollectionApi } from '../../core/collection-api';
import { subtitle } from '../../core/format';
import { errorMessage } from '../../core/latest';
import { ItemSummary, LookupResult, Suggestion } from '../../core/models';
import { Cover } from '../../shared/cover';
import { ItemTile } from '../../shared/item-tile';
import { createReader } from './barcode-reader';

const PAUSE_MS = 150;
const WIDTH = 960;

type CameraState = 'starting' | 'on' | 'denied' | 'unavailable';

@Component({
  selector: 'app-scan',
  imports: [UiAlert, UiButton, UiIconButton, UiTextField, Cover, ItemTile],
  changeDetection: ChangeDetectionStrategy.OnPush,
  template: `
    <div class="page narrow">
      <h1>Scanner</h1>
      <div class="camera" [class.off]="camera() === 'denied' || camera() === 'unavailable'" [hidden]="code() !== null">
        <video #video playsinline muted [attr.aria-label]="'Image de l’appareil photo'"></video>
        <span class="aim" aria-hidden="true"></span>
        @if (torch() !== null) { <button type="button" class="torch" uiIconButton icon="flashlight" variant="secondary" [label]="torch() ? 'Éteindre la lampe' : 'Allumer la lampe'" (click)="toggleTorch()"></button> }
      </div>
      @if (code() === null) {
        @switch (camera()) {
          @case ('starting') { <p class="muted" role="status">Ouverture de l’appareil photo…</p> }
          @case ('on') { <p class="muted" role="status">Placez le code-barres dans le cadre.</p> }
          @case ('denied') { <ui-alert tone="warning" [autoHide]="false">L’accès à l’appareil photo est refusé. Autorisez-le dans les réglages du navigateur, ou tapez le code.</ui-alert> }
          @case ('unavailable') { <p class="muted">Pas d’appareil photo ici : tapez le code.</p> }
        }
        <form class="manual" (submit)="$event.preventDefault(); submit()">
          <ui-text-field label="Code-barres ou ISBN" [(value)]="typed" />
          <button type="submit" uiButton variant="outline">Chercher</button>
        </form>
      } @else {
        <div class="page-head">
          <p class="num">Code {{ code() }}</p>
          <button type="button" uiButton variant="outline" icon="scan-barcode" (click)="next()">Scanner un autre</button>
        </div>
        @if (busy()) { <p class="muted" role="status">Recherche…</p> }
        @if (failure(); as text) { <ui-alert tone="danger" [autoHide]="false">{{ text }}</ui-alert> }
        @if (known().length) {
          <section class="stack">
            <h2>{{ known()[0].status === 'owned' ? 'Déjà dans la collection' : 'Déjà dans les souhaits' }}</h2>
            <div class="shelf">@for (item of known(); track item.id) { <app-item-tile [item]="item" /> }</div>
          </section>
        } @else if (!busy() && !failure()) {
          @if (found()?.unavailable?.length) { <ui-alert tone="warning" [autoHide]="false">Source indisponible pour le moment : {{ found()?.unavailable?.join(', ') }}.</ui-alert> }
          <h2>Pas encore dans la collection</h2>
          @for (s of found()?.items ?? []; track $index) {
            <div class="panel hit">
              <app-cover [kind]="s.kind" [title]="s.title" [remoteUrl]="s.coverUrl" />
              <div class="stack">
                <div><strong>{{ s.title }}</strong><p>{{ line(s) }}</p><p class="small muted">{{ s.year }} {{ s.publisher }} · {{ s.source }}</p></div>
                @if (auth.canEdit()) {
                  <div class="row">
                    <button type="button" uiButton icon="plus" (click)="add(s, false)">Ajouter</button>
                    <button type="button" uiButton variant="outline" icon="heart" (click)="add(s, true)">Souhaiter</button>
                  </div>
                }
              </div>
            </div>
          } @empty {
            @if (auth.canEdit()) {
              <p>Aucune source ne connaît ce code. Remplissez la fiche une fois : le code sera reconnu ensuite.</p>
              <div><button type="button" uiButton icon="plus" (click)="add({ barcode: code() }, false)">Créer la fiche</button></div>
            }
          }
        }
      }
    </div>
  `,
  styles: `
    .narrow { max-width: 44rem; }
    .camera { position: relative; aspect-ratio: 4 / 3; overflow: hidden; background: #000; border-radius: var(--ui-radius-lg); }
    .camera.off, .camera[hidden] { display: none; }
    video { width: 100%; height: 100%; object-fit: cover; }
    .aim { position: absolute; inset: 32% 10%; border: 3px solid #fff; border-radius: var(--ui-radius-md); box-shadow: 0 0 0 100vmax rgb(0 0 0 / 0.45); }
    .torch { position: absolute; right: var(--ui-space-3); bottom: var(--ui-space-3); }
    .manual { display: flex; align-items: end; gap: var(--ui-space-2); }
    .manual ui-text-field { flex: 1; min-width: 0; }
    .hit { display: grid; grid-template-columns: 6rem minmax(0, 1fr); gap: var(--ui-space-4); }
    .hit app-cover { height: 8.5rem; }
  `,
})
export class ScanPage {
  private readonly api = inject(CollectionApi);
  private readonly router = inject(Router);
  protected readonly auth = inject(AuthService);
  private readonly video = viewChild.required<ElementRef<HTMLVideoElement>>('video');
  private readonly canvas = document.createElement('canvas');
  private stream: MediaStream | null = null;
  private stopped = false;
  private previous: string | null = null;

  protected readonly camera = signal<CameraState>('starting');
  protected readonly torch = signal<boolean | null>(null);
  protected readonly typed = signal('');
  protected readonly code = signal<string | null>(null);
  protected readonly busy = signal(false);
  protected readonly failure = signal<string | null>(null);
  protected readonly known = signal<readonly ItemSummary[]>([]);
  protected readonly found = signal<LookupResult | null>(null);
  protected readonly line = subtitle;

  constructor() {
    afterNextRender(() => void this.start());
    inject(DestroyRef).onDestroy(() => {
      this.stopped = true;
      this.stream?.getTracks().forEach((track) => track.stop());
    });
  }

  protected submit(): void {
    const code = this.typed().trim();
    if (code) this.handle(code);
  }

  protected next(): void {
    this.code.set(null);
    this.typed.set('');
    this.previous = null;
  }

  protected add(suggestion: Partial<Suggestion>, wish: boolean): void {
    this.api.draft.set(suggestion);
    void this.router.navigate(['/ajouter'], { queryParams: wish ? { souhait: 1 } : {} });
  }

  protected async toggleTorch(): Promise<void> {
    const on = !this.torch();
    try {
      await this.stream?.getVideoTracks()[0].applyConstraints({ advanced: [{ torch: on } as MediaTrackConstraintSet] });
      this.torch.set(on);
    } catch {
      this.torch.set(null);
    }
  }

  private async start(): Promise<void> {
    if (!('mediaDevices' in navigator)) {
      this.camera.set('unavailable');
      return;
    }
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: 'environment', width: { ideal: 1920 }, height: { ideal: 1080 } } });
      if (this.stopped) {
        stream.getTracks().forEach((track) => track.stop());
        return;
      }
      this.stream = stream;
      const video = this.video().nativeElement;
      video.srcObject = stream;
      await video.play();
      const capabilities = stream.getVideoTracks()[0].getCapabilities() as MediaTrackCapabilities & { torch?: boolean };
      this.torch.set(capabilities.torch ? false : null);
      this.camera.set('on');
      await this.loop();
    } catch (error) {
      this.camera.set(error instanceof DOMException && error.name === 'NotAllowedError' ? 'denied' : 'unavailable');
    }
  }

  private async loop(): Promise<void> {
    const read = await createReader();
    while (!this.stopped) {
      if (this.code() === null && document.visibilityState === 'visible' && this.capture()) {
        const value = await read(this.canvas).catch(() => null);
        // Deux lectures identiques de suite : écarte les erreurs d'une image floue.
        if (value && value === this.previous && this.code() === null) {
          if ('vibrate' in navigator) navigator.vibrate(60);
          this.handle(value);
        }
        this.previous = value;
      }
      await new Promise((resolve) => setTimeout(resolve, PAUSE_MS));
    }
  }

  /** Bande centrale de l'image, un peu plus large que le cadre. */
  private capture(): boolean {
    const video = this.video().nativeElement;
    const context = this.canvas.getContext('2d', { willReadFrequently: true });
    if (!video.videoWidth || !context) return false;
    const height = video.videoHeight * 0.6;
    this.canvas.width = WIDTH;
    this.canvas.height = Math.round((WIDTH * height) / video.videoWidth);
    context.drawImage(video, 0, video.videoHeight * 0.2, video.videoWidth, height, 0, 0, this.canvas.width, this.canvas.height);
    return true;
  }

  private handle(code: string): void {
    this.code.set(code);
    this.busy.set(true);
    this.failure.set(null);
    this.known.set([]);
    this.found.set(null);
    const lookup: Observable<LookupResult | null> = this.auth.canEdit() ? this.api.lookup(code, null) : of(null);
    forkJoin({ known: this.api.duplicates({ barcode: code }), found: lookup.pipe(catchError(() => of(null))) }).subscribe({
      next: ({ known, found }) => {
        this.busy.set(false);
        this.known.set(known.items);
        this.found.set(found);
        if (found && !found.barcode) this.failure.set('Ce code est invalide : vérifiez les chiffres.');
      },
      error: (e: unknown) => {
        this.busy.set(false);
        this.failure.set(errorMessage(e));
      },
    });
  }
}
