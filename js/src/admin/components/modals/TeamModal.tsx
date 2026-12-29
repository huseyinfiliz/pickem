import Form from 'flarum/common/components/Form';
import FormModal, { IFormModalAttrs } from 'flarum/common/components/FormModal';
import app from 'flarum/admin/app';
import type Mithril from 'mithril';
import Button from 'flarum/common/components/Button';
import { slug } from 'flarum/common/utils/string';
import Team from '../../../common/models/Team';

interface ITeamModalAttrs extends IFormModalAttrs {
  team?: Team | null;
  onsave: () => void;
}

export default class TeamModal extends FormModal<ITeamModalAttrs> {
  private team: Team | null | undefined;
  private name: string = '';
  private slug: string = '';
  private logoPath: string = '';
  loading: boolean = false;
  private uploadLoading: boolean = false;

  oninit(vnode: any) {
    super.oninit(vnode);
    this.team = this.attrs.team;
    if (this.team) {
      this.name = this.team.name() || '';
      this.slug = this.team.slug() || '';
      this.logoPath = this.team.logoPath() || '';
    }
  }

  className(): string {
    return 'TeamModal Modal--small';
  }

  title(): Mithril.Children {
    return this.team ? app.translator.trans('huseyinfiliz-pickem.lib.actions.edit') : app.translator.trans('huseyinfiliz-pickem.lib.actions.create');
  }

  content() {
    // Check whether FoF Upload is enabled.
    const hasFofUpload = 'fof-upload' in (app.data.extensions ?? {});

    return (
      <div className="Modal-body">
        <Form>
          <div className="Form-group">
            <label>{app.translator.trans('huseyinfiliz-pickem.lib.form.name')}</label>
            <input
              className="FormControl"
              type="text"
              value={this.name}
              oninput={(e: InputEvent) => {
                this.name = (e.target as HTMLInputElement).value;
                if (!this.team) {
                  this.slug = slug(this.name);
                }
              }}
            />
          </div>

          <div className="Form-group">
            <label>{app.translator.trans('huseyinfiliz-pickem.lib.form.slug')}</label>
            <input
              className="FormControl"
              type="text"
              value={this.slug}
              oninput={(e: InputEvent) => {
                this.slug = (e.target as HTMLInputElement).value;
              }}
            />
          </div>

          <div className="Form-group">
            <label>{app.translator.trans('huseyinfiliz-pickem.lib.form.logo_url')}</label>

            <div
              style={{
                display: 'flex',
                gap: '8px',
              }}
            >
              <input
                className="FormControl"
                type="text"
                value={this.logoPath}
                oninput={(e: InputEvent) => {
                  this.logoPath = (e.target as HTMLInputElement).value;
                }}
                placeholder="https://example.com/logo.png"
                style={{
                  flex: 1,
                }}
              />

              {hasFofUpload && (
                <>
                  <input
                    id="pickem-logo-upload"
                    type="file"
                    accept="image/*"
                    style={{
                      display: 'none',
                    }}
                    onchange={this.handleUpload.bind(this)}
                  />
                  <Button
                    className="Button Button--icon"
                    icon="fas fa-cloud-upload-alt"
                    loading={this.uploadLoading}
                    onclick={() => {
                      const fileInput = document.getElementById('pickem-logo-upload');
                      if (fileInput) fileInput.click();
                    }}
                    title="Upload with FoF Upload"
                    type="button"
                  />
                </>
              )}
            </div>

            {this.logoPath && (
              <div
                style={{
                  marginTop: '10px',
                }}
              >
                <img
                  src={this.logoPath}
                  alt="Logo preview"
                  style={{
                    maxWidth: '100px',
                    maxHeight: '100px',
                    border: '1px solid #ddd',
                    padding: '5px',
                    borderRadius: '4px',
                  }}
                  onerror={(e: any) => {
                    e.target.style.display = 'none';
                  }}
                />
              </div>
            )}
          </div>

          <div className="Form-group">
            <Button className="Button Button--primary" type="submit" loading={this.loading}>
              {app.translator.trans('huseyinfiliz-pickem.lib.buttons.save')}
            </Button>
          </div>
        </Form>
      </div>
    );
  }

  async handleUpload(e: Event) {
    const target = e.target as HTMLInputElement;
    if (!target.files || target.files.length === 0) return;

    const file = target.files[0];
    const formData = new FormData();
    formData.append('files[]', file);

    this.uploadLoading = true;
    m.redraw();

    try {
      // Send the raw FormData payload to the FoF Upload API endpoint.
      const response: any = await app.request({
        method: 'POST',
        url: app.forum.attribute('apiUrl') + '/fof/upload',
        body: formData,
        serialize: (raw: any) => raw,
      });

      // Extract the uploaded asset URL from the JSON:API response.
      if (response && response.data && response.data[0] && response.data[0].attributes) {
        this.logoPath = response.data[0].attributes.url;
        app.alerts.show({ type: 'success' }, app.translator.trans('huseyinfiliz-pickem.lib.messages.saved'));
      }
    } catch (error: any) {
      console.error('Logo upload failed:', error);
      app.alerts.show({ type: 'error' }, 'Upload failed. Check console for details.');
    } finally {
      this.uploadLoading = false;
      // Clear the file input so the same file can be selected again.
      target.value = '';
      m.redraw();
    }
  }

  async onsubmit(e: SubmitEvent) {
    e.preventDefault();
    this.loading = true;
    m.redraw();
    const data = {
      name: this.name,
      slug: this.slug,
      logoPath: this.logoPath.trim() || null,
    };
    try {
      const promise = this.team ? this.team.save(data) : app.store.createRecord('pickem-teams').save(data);

      await promise;
      this.attrs.onsave();
      this.hide();
    } catch (error: any) {
      this.loading = false;
      this.alertAttrs = error.alert;
      m.redraw();
    }
  }
}
