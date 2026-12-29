import app from 'flarum/admin/app';
import ExtensionPage, { type ExtensionPageAttrs } from 'flarum/admin/components/ExtensionPage';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Alert from 'flarum/common/components/Alert';
import type { TabItem } from 'flarum/common/components/Tabs';
import type ItemList from 'flarum/common/utils/ItemList';
import type Mithril from 'mithril';
import TeamsTab from './TeamsTab';
import SeasonsTab from './SeasonsTab';
import WeeksTab from './WeeksTab';
import EventsTab from './EventsTab';
import SettingsTab from './SettingsTab';

const PICKEM_TABS = new Set(['events', 'teams', 'seasons', 'weeks', 'settings']);

export default class PickemPage extends ExtensionPage {
  private dataLoading: boolean = true;
  private error: string | null = null;

  oninit(vnode: Mithril.Vnode<ExtensionPageAttrs, this>) {
    super.oninit(vnode);

    this.loadData();
  }

  async loadData() {
    try {
      await Promise.all([app.store.find('pickem-teams'), app.store.find('pickem-seasons'), app.store.find('pickem-weeks', { include: 'season' })]);
      this.error = null;
    } catch (error: any) {
      console.error('Pickem admin data load error:', error);
      this.error = error.message || 'An unknown error occurred while loading data.';
    } finally {
      this.dataLoading = false;
      m.redraw();
    }
  }

  pageTabItems(): ItemList<TabItem> {
    const items = super.pageTabItems();

    items.add(
      'events',
      {
        id: 'events',
        label: app.translator.trans('huseyinfiliz-pickem.lib.nav.matches'),
        icon: 'fas fa-futbol',
      },
      100
    );
    items.add(
      'teams',
      {
        id: 'teams',
        label: app.translator.trans('huseyinfiliz-pickem.lib.nav.teams'),
        icon: 'fas fa-users',
      },
      90
    );
    items.add(
      'seasons',
      {
        id: 'seasons',
        label: app.translator.trans('huseyinfiliz-pickem.lib.nav.seasons'),
        icon: 'fas fa-calendar-alt',
      },
      80
    );
    items.add(
      'weeks',
      {
        id: 'weeks',
        label: app.translator.trans('huseyinfiliz-pickem.lib.nav.weeks'),
        icon: 'fas fa-calendar-week',
      },
      70
    );
    items.add(
      'settings',
      {
        id: 'settings',
        label: app.translator.trans('huseyinfiliz-pickem.lib.nav.settings'),
        icon: 'fas fa-cogs',
      },
      60
    );

    return items;
  }

  pageTabContent(tab: string, vnode: Mithril.VnodeDOM<ExtensionPageAttrs, this>): Mithril.Children {
    if (!PICKEM_TABS.has(tab)) {
      return super.pageTabContent(tab, vnode);
    }

    let tabContent: Mithril.Children;

    if (this.dataLoading) {
      tabContent = (
        <div className="LoadingState">
          <LoadingIndicator />
        </div>
      );
    } else if (this.error) {
      tabContent = <Alert type="error">{this.error}</Alert>;
    } else {
      switch (tab) {
        case 'teams':
          tabContent = <TeamsTab />;
          break;
        case 'seasons':
          tabContent = <SeasonsTab />;
          break;
        case 'weeks':
          tabContent = <WeeksTab />;
          break;
        case 'settings':
          tabContent = <SettingsTab />;
          break;
        case 'events':
        default:
          tabContent = <EventsTab />;
          break;
      }
    }

    return (
      <div className="ExtensionPage-settings PickemPage">
        <div className="PickemPage-content">{tabContent}</div>
      </div>
    );
  }
}
