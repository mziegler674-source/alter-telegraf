#!/usr/bin/env -S node
import type { Contract as End } from '../../snapshots/81680afa0003442a2b44dd1f17a62b7eba781d755bbc519a24a96de2197d5893/contract';
import endContract from '../../snapshots/81680afa0003442a2b44dd1f17a62b7eba781d755bbc519a24a96de2197d5893/contract.json' with { type: 'json' };
import type { Contract as Start } from '../../snapshots/9d59143b657cf231e47c170e01773395c275c97c0ef148e54d735515afbb0bc0/contract';
import startContract from '../../snapshots/9d59143b657cf231e47c170e01773395c275c97c0ef148e54d735515afbb0bc0/contract.json' with { type: 'json' };
import { Migration, MigrationCLI, col } from '@prisma/orm-postgres/migration';

export default class M extends Migration<Start, End> {
  override readonly startContractJson = startContract;
  override readonly endContractJson = endContract;

  override get operations() {
    return [
      this.addColumn({
        schema: 'hotel',
        table: 'booking',
        column: col('cardBrand', 'text', { codecRef: { codecId: 'pg/text@1' } }),
      }),
      this.addColumn({
        schema: 'hotel',
        table: 'booking',
        column: col('cardLast4', 'text', { codecRef: { codecId: 'pg/text@1' } }),
      }),
    ];
  }
}

MigrationCLI.run(import.meta.url, M);
