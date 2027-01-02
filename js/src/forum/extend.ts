import Extend from 'flarum/common/extenders';
import commonExtenders from '../common/extend';

export default [...commonExtenders, new Extend.Routes().add('pickem', '/pickem', () => import('./components/PickemPage'))];
