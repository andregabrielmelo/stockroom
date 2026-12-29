import { ChangeDetectionStrategy, Component, computed, input } from '@angular/core';
import { HlmBadge } from '@spartan-ng/helm/badge';
import type { OrderStatus } from '../../types/orders-model';

const VARIANTS = {
  draft: 'outline',
  confirmed: 'default',
  shipped: 'secondary',
  cancelled: 'destructive',
} as const satisfies Record<OrderStatus, string>;

/** An order's status, as a badge. */
@Component({
  selector: 'app-order-status-badge',
  imports: [HlmBadge],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './order-status-badge.html',
})
export class OrderStatusBadge {
  readonly status = input.required<OrderStatus>();
  protected readonly variant = computed(() => VARIANTS[this.status()]);
}
