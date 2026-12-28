import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { Observable, of, switchMap } from 'rxjs';
import { Kind } from './kinds';
import { CoverResult, Item, ItemInput, ItemSummary, LookupResult, Series, Suggestion } from './models';

@Injectable({ providedIn: 'root' })
export class CollectionApi {
  private readonly http = inject(HttpClient);

  /** Fiche choisie sur la page Scanner, reprise par le formulaire d'ajout. */
  readonly draft = signal<Partial<Suggestion> | null>(null);

  lookup(q: string, kind: Kind | null): Observable<LookupResult> {
    return this.http.get<LookupResult>('/api/lookup', { params: kind ? { q, kind } : { q } });
  }

  covers(q: string, kind: Kind): Observable<CoverResult> {
    return this.http.get<CoverResult>('/api/lookup/covers', { params: { q, kind } });
  }

  duplicates(query: { barcode?: string; kind?: Kind; title?: string; volume?: number | null; reference?: string }): Observable<{ items: ItemSummary[] }> {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(query)) if (value !== null && value !== '') params = params.set(key, value);
    return this.http.get<{ items: ItemSummary[] }>('/api/items/duplicates', { params });
  }

  save(id: string | null, input: ItemInput): Observable<Item> {
    return id ? this.http.put<Item>(this.item(id), input) : this.http.post<Item>('/api/items', input);
  }

  remove(id: string): Observable<unknown> {
    return this.http.delete(this.item(id));
  }

  downloadCover(id: string, url: string): Observable<Item> {
    return this.http.post<Item>(`${this.item(id)}/cover`, { url }).pipe(
      // Image choisie exprès : elle passe devant les photos déjà présentes.
      switchMap((item) => {
        const added = item.photos.at(-1);
        return added && added !== item.coverId ? this.makeCover(added) : of(item);
      }),
    );
  }

  uploadPhoto(id: string, photo: Blob): Observable<Item> {
    const form = new FormData();
    form.append('photo', photo, 'photo');
    return this.http.post<Item>(`${this.item(id)}/photos`, form);
  }

  makeCover(photoId: string): Observable<Item> {
    return this.http.put<Item>(`/api/photos/${encodeURIComponent(photoId)}/cover`, null);
  }

  removePhoto(photoId: string): Observable<Item> {
    return this.http.delete<Item>(`/api/photos/${encodeURIComponent(photoId)}`);
  }

  lend(id: string, loan: { borrower: string; lentOn: string; dueOn: string | null }): Observable<Item> {
    return this.http.post<Item>(`${this.item(id)}/loans`, loan);
  }

  giveBack(loanId: string): Observable<Item> {
    return this.http.post<Item>(`/api/loans/${encodeURIComponent(loanId)}/return`, null);
  }

  updateSeries(id: string, input: { name: string; total: number | null }): Observable<Series> {
    return this.http.put<Series>(`/api/series/${encodeURIComponent(id)}`, input);
  }

  wishMissing(id: string): Observable<Series> {
    return this.http.post<Series>(`/api/series/${encodeURIComponent(id)}/wish-missing`, null);
  }

  private item(id: string): string {
    return `/api/items/${encodeURIComponent(id)}`;
  }
}
