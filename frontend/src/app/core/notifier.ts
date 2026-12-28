import { Injectable, signal } from '@angular/core';
import { errorMessage } from './latest';

export interface Notice {
  readonly text: string;
  readonly tone: 'success' | 'danger';
}

/** Message bref en bas d'écran, lu par les lecteurs d'écran (zone live dans la coque de l'application). */
@Injectable({ providedIn: 'root' })
export class Notifier {
  private timer?: ReturnType<typeof setTimeout>;
  readonly notice = signal<Notice | null>(null);

  success(text: string): void {
    this.show({ text, tone: 'success' }, 3500);
  }

  error(error: unknown): void {
    this.show({ text: errorMessage(error), tone: 'danger' }, 8000);
  }

  /** Message d'erreur rédigé côté client. */
  fail(text: string): void {
    this.show({ text, tone: 'danger' }, 8000);
  }

  clear(): void {
    this.notice.set(null);
  }

  private show(notice: Notice, duration: number): void {
    clearTimeout(this.timer);
    this.notice.set(notice);
    this.timer = setTimeout(() => this.clear(), duration);
  }
}
