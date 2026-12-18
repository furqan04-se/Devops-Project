import { Component, inject, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { KeyValuePipe } from '@angular/common';
import { RecordDetail, RecordPage, RecordsService } from '../records.service';

@Component({
  selector: 'app-records-panel',
  imports: [FormsModule, KeyValuePipe],
  templateUrl: './records-panel.html',
  styleUrl: './records-panel.css',
})
export class RecordsPanel {
  readonly pageSize = 8;
  /** Emitted when the user wants to predict for a catalog record. */
  readonly useRecord = output<RecordDetail>();

  private records = inject(RecordsService);

  page = signal<RecordPage | null>(null);
  selected = signal<RecordDetail | null>(null);
  error = signal('');
  filter = '';
  offset = 0;

  constructor() {
    this.load();
  }

  load(offset = this.offset): void {
    this.offset = Math.max(0, offset);
    this.records.list(this.pageSize, this.offset, this.filter).subscribe({
      next: (p) => {
        this.page.set(p);
        this.error.set('');
      },
      error: () => this.error.set('Could not load records from the PHP API.'),
    });
  }

  applyFilter(): void {
    this.selected.set(null);
    this.load(0);
  }

  view(id: number): void {
    this.records.get(id).subscribe({
      next: (r) => this.selected.set(r),
      error: () => this.error.set(`Could not load record ${id}.`),
    });
  }

  keepOrder(): number {
    return 0;
  }
}
