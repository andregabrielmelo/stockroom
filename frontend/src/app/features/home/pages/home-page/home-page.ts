import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { NgIcon, provideIcons } from '@ng-icons/core';
import { lucideArrowRight } from '@ng-icons/lucide';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { Permission } from '../../../../core/enums/permissions';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { DashboardPanel } from '../../components/dashboard/dashboard';

/**
 * The signed-in start page: who is signed in and, for those with dashboard:read, the dashboard;
 * for everyone else, the way to their profile (and the users, for admins).
 */
@Component({
  selector: 'app-home-page',
  imports: [RouterLink, NgIcon, HlmButton, HlmCardImports, DashboardPanel],
  providers: [provideIcons({ lucideArrowRight })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './home-page.html',
})
export class HomePage {
  private readonly currentUser = inject(CurrentUserService);

  // From GET /api/v1/users/me, which the route's guard has already loaded.
  protected readonly profile = this.currentUser.profile;
  protected readonly canSeeDashboard = computed(
    () => this.profile() !== null && this.currentUser.hasPermission(Permission.DashboardRead),
  );
  protected readonly canManageUsers = computed(
    () => this.profile() !== null && this.currentUser.hasPermission(Permission.UsersRead),
  );
}
