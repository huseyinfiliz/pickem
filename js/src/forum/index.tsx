import IndexSidebar from 'flarum/forum/components/IndexSidebar';
import app from 'flarum/forum/app';
import { extend as extendPrototype } from 'flarum/common/extend';
import LinkButton from 'flarum/common/components/LinkButton';
import EventResultNotification from './components/EventResultNotification';

export { default as extend } from './extend';

app.initializers.add('huseyinfiliz/pickem', () => {
  extendPrototype(IndexSidebar.prototype, 'navItems', function (items) {
    if (app.forum.attribute('pickem.canView')) {
      items.add(
        'pickem',
        LinkButton.component(
          {
            href: app.route('pickem'),
            icon: 'fas fa-trophy',
          },
          app.translator.trans('huseyinfiliz-pickem.lib.nav.pickem')
        ),
        85
      );
    }
  });

  app.notificationComponents.pickem_event_result = EventResultNotification;
});
