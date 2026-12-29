import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { rxResource } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { NgIcon, provideIcons } from '@ng-icons/core';
import { lucideArrowRight } from '@ng-icons/lucide';
import { HlmBadge } from '@spartan-ng/helm/badge';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { problemMessage } from '../../../../core/types/problem';
import { DashboardService } from '../../services/dashboard-service';
import type { OrderStatus, RecentMovement } from '../../types/dashboard-model';

const STATUSES: readonly { value: OrderStatus; label: string }[] = [
  { value: 'draft', label: 'Drafts' },
  { value: 'confirmed', label: 'Confirmed, to ship' },
  { value: 'shipped', label: 'Shipped' },
  { value: 'cancelled', label: 'Cancelled' },
];

const WHEN = new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short' });

/**
 * The workspace at a glance: products, those low on stock, orders by status, and the latest
 * stock movements; each links to the list behind it.
 */
@Component({
  selector: 'app-dashboard',
  imports: [RouterLink, NgIcon, HlmBadge, HlmButton, HlmCardImports],
  providers: [provideIcons({ lucideArrowRight })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './dashboard.html',
})
export class DashboardPanel {
  private readonly service = inject(DashboardService);

  protected readonly dashboard = rxResource({ stream: () => this.service.get() });
  protected readonly data = computed(() =>
    this.dashboard.hasValue() ? this.dashboard.value() : null,
  );
  protected readonly loadError = computed(() => {
    const error = this.dashboard.error();
    return error === undefined ? null : problemMessage(error, 'Could not load the dashboard.');
  });
  protected readonly statuses = STATUSES;

  protected when(movement: RecentMovement): string {
    return WHEN.format(new Date(movement.created_at));
  }

  protected signed(delta: number): string {
    return delta > 0 ? `+${String(delta)}` : `−${String(Math.abs(delta))}`;
  }
}
