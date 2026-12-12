import { NotificationListPage } from '@/components/notifications/notification-list-page';
import type { NotificationListProps } from '@/components/notifications/notification-list-page';

export default function Notifications(props: NotificationListProps) {
    return <NotificationListPage {...props} />;
}
