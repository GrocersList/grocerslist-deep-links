// An AJAX action WordPress or the plugin refused, with what it answered: the
// HTTP status, and wp_send_json_error()'s data when there was any.
export class AjaxError extends Error {
  readonly status: number;
  readonly data: unknown;

  constructor(action: string, status: number, data: unknown) {
    super(`Failed action: ${action}`);
    this.name = 'AjaxError';
    this.status = status;
    this.data = data;
  }
}
