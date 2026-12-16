import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Alert from 'flarum/common/components/Alert';
import LinkButton from 'flarum/common/components/LinkButton';
import writingReady from '../utils/writingReady';

export default class AiNotice extends Component {
  view() {
    if (writingReady()) return null;

    return (
      <Alert
        type="warning"
        dismissible={false}
        controls={[
          <LinkButton className="Button Button--link" href={app.route('extension', { id: 'flarum-ai', tab: 'features' })}>
            {app.translator.trans('ianm-ai-chatterbox.admin.ai.not_ready_button')}
          </LinkButton>,
        ]}
      >
        {app.translator.trans('ianm-ai-chatterbox.admin.ai.not_ready')}
      </Alert>
    );
  }
}
