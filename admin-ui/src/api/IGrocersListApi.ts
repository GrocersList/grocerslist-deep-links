import type { GrocersListPluginState } from './GrocersListApiMock.ts';

export interface IGrocersListApi {
  updateApiKey(apiKey: string): Promise<void>;
  getState(): Promise<GrocersListPluginState>;
  updateUseLinkstaLinks(enabled: boolean): Promise<void>;
  updateContentSync(enabled: boolean): Promise<void>;
  triggerMigrate(): Promise<void>;
  clearCache(): Promise<void>;
  clearSettings(): Promise<void>;
  getMigrationStatus(): Promise<MigrationStatus>;
  getLinkCountInfo(): Promise<LinkCountInfo>;
  getQueueStats(): Promise<QueueStats>;
  processQueue(): Promise<ProcessQueueResult>;
  resetFailedPosts(): Promise<ResetFailedResult>;
  getUrlMappings(limit?: number): Promise<UrlMapping[]>;
  updateMembershipsEnabled(enabled: boolean): Promise<void>;
  getSalesPageState(): Promise<SalesPageState>;
  createSalesPage(slug: string): Promise<SalesPageState>;
  regenerateSalesPage(slug: string): Promise<SalesPageState>;
  addSalesPageToMenu(menuId: number, label: string): Promise<SalesPageState>;
  updateSalesPageMenuItemLabel(label: string): Promise<SalesPageState>;
  removeSalesPageFromMenu(): Promise<SalesPageState>;
  removeSalesPage(): Promise<SalesPageState>;
  getFormSpamProtection(): Promise<FormSpamProtection>;
  updateFormSpamProtection(enabled: boolean): Promise<FormSpamProtection>;
  getSpamProtectionSettings(): Promise<SpamProtectionSettings>;
  updateSpamProtectionSettings(
    update: SpamProtectionUpdate
  ): Promise<SpamProtectionSettings>;
}

export type CaptchaProvider = 'gro' | 'recaptcha_v3' | 'turnstile';

// The creator's spam-protection switch, which GRO keeps. Without one, why:
// no working API key, a GRO without the switch, or GRO not answering.
export type FormSpamProtection =
  | { available: true; enabled: boolean }
  | {
      available: false;
      reason: 'not_connected' | 'unavailable' | 'unreachable';
    };

// What the plugin keeps: whether a secret key is saved, never the key.
// usesOwnKeys: the provider is an own one with both its keys saved.
// problem: what that check last ran into, letting a signup through
// unchecked, until a token passes or a key changes: its provider refusing
// the secret key, or not answering (at: Unix seconds). report: a site key a
// visitor's browser says its provider refused, which refuses every signup,
// until the same: the provider's code, and the server's line for it in the
// site's language. notes: a save's lines about a secret key its provider
// could not check.
export type SpamProtectionSettings = {
  provider: CaptchaProvider;
  usesOwnKeys: boolean;
  recaptchaV3: { siteKey: string; hasSecretKey: boolean; minScore: number };
  turnstile: { siteKey: string; hasSecretKey: boolean };
  problem: { reason: 'secret' | 'unavailable'; at: number } | null;
  report: { code: string; at: number; message: string } | null;
  notes?: string[];
};

// A save. A field left out keeps what is saved; a secret key goes only to
// replace the saved one, and the clear flags remove it. The score goes as
// typed: the server refuses one that is not a number from 0 to 1.
export type SpamProtectionUpdate = {
  provider: CaptchaProvider;
  recaptchaV3SiteKey?: string;
  recaptchaV3SecretKey?: string;
  clearRecaptchaV3SecretKey?: boolean;
  recaptchaV3MinScore?: string;
  turnstileSiteKey?: string;
  turnstileSecretKey?: string;
  clearTurnstileSecretKey?: boolean;
};

// A field the server refused a save for, by its name in the request.
export type FieldError = { field: string; message: string };

export type SalesPageInfo = {
  id: number;
  slug: string;
  title: string;
  status: string;
  editUrl: string;
  previewUrl: string;
  viewUrl: string;
};

export type SalesPageMenu = {
  id: number;
  name: string;
};

export type SalesPageState = {
  page: SalesPageInfo | null;
  menuItemId: number;
  menuItemLabel: string;
  menus: SalesPageMenu[];
  primaryMenuId: number;
  isBlockTheme: boolean;
  menuEditorUrl: string;
  siteEditorUrl: string;
  supportsPattern: boolean;
};

export type MatchedLinks = {
  postsWithLinks: number;
  totalLinks: number;
};

export type MigrationStatus = {
  isComplete: boolean;
  isRunning: boolean;
  lastMigrationStartedAt: number;
  lastMigrationCompletedAt: number;
};

export type LinkCountInfo = {
  totalPosts: number;
  postsWithLinks: number;
  totalAmazonLinks: number;
  totalMappedLinks: number;
  totalUnmappedLinks: number;
};

export type MigrationResponse = {
  flagged?: number;
  alreadyRunning?: boolean;
  message?: string;
};

export type PostGatingOptions = {
  postGated: boolean;
  recipeCardGated: boolean;
};

export type QueueStats = {
  total: number;
  pending: number;
  processing: number;
  completed: number;
  failed: number;
  nextScheduledRun?: string;
};

export type ProcessQueueResult = {
  processed: number;
  errors: number;
};

export type ResetFailedResult = {
  reset: number;
};

export type UrlMapping = {
  id: number;
  original_url: string;
  linksta_url: string;
  link_hash: string;
  created_at: string;
};
