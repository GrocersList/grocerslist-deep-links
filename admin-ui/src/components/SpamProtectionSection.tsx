import { useEffect, useRef, useState } from 'react';

import { Security } from '@mui/icons-material';
import LoadingButton from '@mui/lab/LoadingButton';
import {
  Alert,
  Box,
  Button,
  CircularProgress,
  Stack,
  TextField,
  Typography,
} from '@mui/material';

import { Section } from './Section';
import { ToggleInput } from './ToggleInput';
import { AjaxError } from '@/api/AjaxError';
import type {
  CaptchaProvider,
  FieldError,
  FormSpamProtection,
  SpamProtectionSettings,
  SpamProtectionUpdate,
} from '@/api/IGrocersListApi';
import { useSetupContext } from '@/hooks/useSetupContext';

type OwnProvider = Exclude<CaptchaProvider, 'gro'>;
type Unavailable = Extract<FormSpamProtection, { available: false }>['reason'];

const PROVIDERS: Array<{ value: CaptchaProvider; label: string }> = [
  { value: 'gro', label: 'GRO (no setup needed)' },
  { value: 'recaptcha_v3', label: 'Google reCAPTCHA v3 (your keys)' },
  { value: 'turnstile', label: 'Cloudflare Turnstile (your keys)' },
];

const PROVIDER_NAMES: Record<OwnProvider, string> = {
  recaptcha_v3: 'Google reCAPTCHA v3',
  turnstile: 'Cloudflare Turnstile',
};

// Each own provider's fields, by the names the save sends and refuses them by,
// and where the provider shows their values.
const FIELDS: Record<
  OwnProvider,
  {
    key: 'recaptchaV3' | 'turnstile';
    site: string;
    secret: string;
    help: string;
    secretHelp?: string;
  }
> = {
  // Google creates and manages reCAPTCHA keys in the Google Cloud console,
  // and the secret its legacy siteverify takes (CaptchaVerifier) is a key's
  // legacy secret key there.
  recaptcha_v3: {
    key: 'recaptchaV3',
    site: 'recaptchaV3SiteKey',
    secret: 'recaptchaV3SecretKey',
    help: 'From the Google Cloud console, under Fraud Defense → Keys: the Key ID of a score-based key for this site’s domain.',
    secretHelp: 'That key’s legacy secret key, from its Integration tab.',
  },
  turnstile: {
    key: 'turnstile',
    site: 'turnstileSiteKey',
    secret: 'turnstileSecretKey',
    help: 'From your Cloudflare dashboard, under Turnstile: a widget for this site’s domain.',
  },
};

const SCORE_FIELD = 'recaptchaV3MinScore';

const COMPANIES: Record<OwnProvider, string> = {
  recaptcha_v3: 'Google',
  turnstile: 'Cloudflare',
};

// What the saved check last ran into (the server keeps it until a token
// passes or a key changes): a signup went through without the check.
const problemOf = (
  provider: OwnProvider,
  problem: NonNullable<SpamProtectionSettings['problem']>
): { severity: 'warning' | 'info'; text: string } => {
  const when = new Date(problem.at * 1000).toLocaleString();
  return problem.reason === 'secret'
    ? {
        severity: 'warning',
        text: `${COMPANIES[provider]} did not accept your saved secret key (${when}). Until you save the right one, signups go through without the check.`,
      }
    : {
        severity: 'info',
        text: `${COMPANIES[provider]} could not be reached to check a signup (${when}), so it went through without the check. This clears at the next signup it checks.`,
      };
};

const UNAVAILABLE: Record<Unavailable, string> = {
  not_connected: 'Save a working API key above to use this switch.',
  unavailable:
    'Your GRO account does not offer this switch yet. The settings below still apply.',
  unreachable:
    'GRO could not be reached to check this switch. Reload the page to try again.',
};

// A saved secret key is kept, replaced with one typed here, or removed.
interface OwnKeys {
  siteKey: string;
  secret: string;
  mode: 'keep' | 'replace' | 'remove';
}

interface Draft {
  provider: CaptchaProvider;
  minScore: string;
  recaptchaV3: OwnKeys;
  turnstile: OwnKeys;
}

const draftOf = (settings: SpamProtectionSettings): Draft => ({
  provider: settings.provider,
  minScore: String(settings.recaptchaV3.minScore),
  recaptchaV3: {
    siteKey: settings.recaptchaV3.siteKey,
    secret: '',
    mode: 'keep',
  },
  turnstile: { siteKey: settings.turnstile.siteKey, secret: '', mode: 'keep' },
});

const isOwn = (provider: CaptchaProvider): provider is OwnProvider =>
  provider !== 'gro';

// The secret key a save sends: a new one, or the flag that removes it.
const secretOf = (keys: OwnKeys, saved: boolean): [string, boolean] => [
  !saved || keys.mode === 'replace' ? keys.secret.trim() : '',
  saved && keys.mode === 'remove',
];

const reasonOf = (error: unknown): Unavailable | null => {
  const reason =
    error instanceof AjaxError
      ? (error.data as { reason?: unknown } | null)?.reason
      : null;
  return reason === 'not_connected' || reason === 'unavailable' ? reason : null;
};

const fieldErrorsOf = (error: unknown): FieldError[] => {
  const errors =
    error instanceof AjaxError
      ? (error.data as { errors?: unknown } | null)?.errors
      : null;
  return Array.isArray(errors)
    ? errors.filter(
        (each): each is FieldError =>
          typeof each?.field === 'string' && typeof each?.message === 'string'
      )
    : [];
};

interface ISecretKeyFieldProps {
  id: string;
  saved: boolean;
  keys: OwnKeys;
  help?: string;
  error?: string;
  onChange: (change: Partial<OwnKeys>) => void;
  inputRef: (element: HTMLInputElement | null) => void;
}

const KEPT = 'Kept on this site only: it is never sent to GRO or shown again.';

// Never the saved key, which the page never has: that one is saved, and can
// be replaced or removed.
const SecretKeyField = ({
  id,
  saved,
  keys,
  help,
  error,
  onChange,
  inputRef,
}: ISecretKeyFieldProps) => {
  if (saved && keys.mode !== 'replace') {
    const removing = keys.mode === 'remove';
    return (
      <Box>
        <Typography variant="body2" id={`${id}-state`}>
          {removing
            ? 'Secret key: saved, and removed when you save.'
            : 'Secret key: saved.'}
        </Typography>
        <Stack
          direction="row"
          spacing={1}
          useFlexGap
          flexWrap="wrap"
          sx={{ mt: 1 }}
        >
          {removing ? (
            <Button
              size="small"
              variant="outlined"
              aria-describedby={`${id}-state`}
              onClick={() => onChange({ mode: 'keep' })}
            >
              Keep it
            </Button>
          ) : (
            <>
              <Button
                size="small"
                variant="outlined"
                aria-describedby={`${id}-state`}
                onClick={() => onChange({ mode: 'replace', secret: '' })}
              >
                Replace secret key
              </Button>
              <Button
                size="small"
                variant="outlined"
                color="error"
                aria-describedby={`${id}-state`}
                onClick={() => onChange({ mode: 'remove', secret: '' })}
              >
                Remove secret key
              </Button>
            </>
          )}
        </Stack>
      </Box>
    );
  }

  return (
    <Stack spacing={1}>
      <TextField
        fullWidth
        id={id}
        type="password"
        label={saved ? 'New secret key' : 'Secret key'}
        value={keys.secret}
        onChange={e => onChange({ secret: e.target.value })}
        error={Boolean(error)}
        helperText={error || (help ? `${help} ${KEPT}` : KEPT)}
        inputRef={inputRef}
        autoComplete="new-password"
        slotProps={{ htmlInput: { spellCheck: false } }}
      />
      {saved && (
        <Button
          size="small"
          sx={{ alignSelf: 'flex-start' }}
          onClick={() => onChange({ mode: 'keep', secret: '' })}
        >
          Keep the saved key
        </Button>
      )}
    </Stack>
  );
};

export const SpamProtectionSection = ({
  addToast,
}: {
  addToast: (success: boolean, message: string) => void;
}) => {
  const { api } = useSetupContext();

  // GRO's switch: null while GRO is asked.
  const [groSwitch, setGroSwitch] = useState<FormSpamProtection | null>(null);
  const [switching, setSwitching] = useState(false);
  const [settings, setSettings] = useState<SpamProtectionSettings | null>(null);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [loadFailed, setLoadFailed] = useState(false);
  const [saving, setSaving] = useState(false);
  // By field name, as the save refuses them.
  const [errors, setErrors] = useState<Record<string, string>>({});
  // The last save's lines about a secret key its provider could not check.
  const [notes, setNotes] = useState<string[]>([]);
  const inputs = useRef<Record<string, HTMLInputElement | null>>({});

  useEffect(() => {
    let mounted = true;
    api
      .getFormSpamProtection()
      .then(next => {
        if (mounted) setGroSwitch(next);
      })
      .catch(() => {
        if (mounted) setGroSwitch({ available: false, reason: 'unreachable' });
      });
    api
      .getSpamProtectionSettings()
      .then(next => {
        if (!mounted) return;
        setSettings(next);
        setDraft(draftOf(next));
      })
      .catch(() => {
        if (mounted) setLoadFailed(true);
      });
    return () => {
      mounted = false;
    };
  }, [api]);

  const handleSwitch = async (enabled: boolean) => {
    setSwitching(true);
    try {
      setGroSwitch(await api.updateFormSpamProtection(enabled));
      addToast(
        true,
        enabled ? 'Spam protection turned on' : 'Spam protection turned off'
      );
    } catch (error) {
      const reason = reasonOf(error);
      if (reason) {
        setGroSwitch({ available: false, reason });
      }
      addToast(false, 'Failed to change spam protection');
    } finally {
      setSwitching(false);
    }
  };

  const setKeys = (provider: OwnProvider, change: Partial<OwnKeys>) =>
    setDraft(current => {
      if (!current) return current;
      const key = FIELDS[provider].key;
      return { ...current, [key]: { ...current[key], ...change } };
    });

  // Only the fields on screen go: what the other provider has saved stays,
  // and no field the creator cannot see is refused.
  const updateOf = (draft: Draft, settings: SpamProtectionSettings) => {
    const update: SpamProtectionUpdate = { provider: draft.provider };
    if (draft.provider === 'recaptcha_v3') {
      const [secret, clear] = secretOf(
        draft.recaptchaV3,
        settings.recaptchaV3.hasSecretKey
      );
      update.recaptchaV3SiteKey = draft.recaptchaV3.siteKey.trim();
      update.recaptchaV3SecretKey = secret;
      update.clearRecaptchaV3SecretKey = clear;
      update.recaptchaV3MinScore = draft.minScore.trim();
    } else if (draft.provider === 'turnstile') {
      const [secret, clear] = secretOf(
        draft.turnstile,
        settings.turnstile.hasSecretKey
      );
      update.turnstileSiteKey = draft.turnstile.siteKey.trim();
      update.turnstileSecretKey = secret;
      update.clearTurnstileSecretKey = clear;
    }
    return update;
  };

  const handleSave = async () => {
    if (!draft || !settings) return;

    setSaving(true);
    setErrors({});
    setNotes([]);
    try {
      const next = await api.updateSpamProtectionSettings(
        updateOf(draft, settings)
      );
      setSettings(next);
      setDraft(draftOf(next));
      setNotes(
        Array.isArray(next.notes)
          ? next.notes.filter(note => typeof note === 'string')
          : []
      );
      addToast(true, 'Spam protection settings saved');
    } catch (error) {
      const refused = fieldErrorsOf(error);
      setErrors(Object.fromEntries(refused.map(e => [e.field, e.message])));
      // Once it shows its error: the field is read out with it.
      if (refused.length) {
        window.requestAnimationFrame(() =>
          inputs.current[refused[0].field]?.focus()
        );
      }
      addToast(
        false,
        refused.length
          ? 'Check the spam protection fields marked in red'
          : 'Failed to save spam protection settings'
      );
    } finally {
      setSaving(false);
    }
  };

  const inputRef = (field: string) => (element: HTMLInputElement | null) => {
    inputs.current[field] = element;
  };

  const switchNote =
    groSwitch === null
      ? 'Checking with GRO…'
      : groSwitch.available
        ? groSwitch.enabled
          ? 'On: your GRO forms check that a person is signing up.'
          : 'Off: your GRO forms run no spam check, whatever you choose below.'
        : UNAVAILABLE[groSwitch.reason];

  const own = draft && isOwn(draft.provider) ? draft.provider : null;
  const savedOwn =
    settings && isOwn(settings.provider) ? settings.provider : null;
  const problem =
    savedOwn && settings?.usesOwnKeys && settings.problem
      ? problemOf(savedOwn, settings.problem)
      : null;
  // Worded on the server, in the site's language.
  const report =
    savedOwn && settings?.usesOwnKeys ? settings.report?.message : null;

  return (
    <Section title="Spam Protection" icon={<Security color="primary" />}>
      <Stack spacing={2}>
        <ToggleInput
          label="Protect GRO forms from bots"
          description={switchNote}
          checked={groSwitch?.available === true && groSwitch.enabled}
          onChange={handleSwitch}
          disabled={groSwitch?.available !== true || switching}
        />

        {draft && settings ? (
          <>
            <TextField
              select
              fullWidth
              id="gl-spam-provider"
              label="Spam check"
              value={draft.provider}
              onChange={e =>
                setDraft({
                  ...draft,
                  provider: e.target.value as CaptchaProvider,
                })
              }
              error={Boolean(errors.provider)}
              helperText={
                errors.provider ||
                (own
                  ? 'Your forms use your keys once both are saved. Until then, they fall back to GRO’s check.'
                  : 'Nothing to enter: GRO’s own check runs on your forms whenever it is on for your account. GRO’s check uses Google reCAPTCHA, which sets a cookie on your site, so mention it in your privacy policy.')
              }
              inputRef={inputRef('provider')}
              slotProps={{ select: { native: true } }}
            >
              {PROVIDERS.map(provider => (
                <option key={provider.value} value={provider.value}>
                  {provider.label}
                </option>
              ))}
            </TextField>

            {savedOwn && !settings.usesOwnKeys && (
              <Alert severity="warning">
                {PROVIDER_NAMES[savedOwn]} needs both its site key and its
                secret key. Until then, your forms use GRO’s check.
              </Alert>
            )}

            {problem && (
              <Alert severity={problem.severity}>{problem.text}</Alert>
            )}

            {report && <Alert severity="warning">{report}</Alert>}

            {own && (
              <Stack spacing={2}>
                <TextField
                  fullWidth
                  id={`gl-spam-${own}-site-key`}
                  label="Site key"
                  value={draft[FIELDS[own].key].siteKey}
                  onChange={e => setKeys(own, { siteKey: e.target.value })}
                  error={Boolean(errors[FIELDS[own].site])}
                  helperText={errors[FIELDS[own].site] || FIELDS[own].help}
                  inputRef={inputRef(FIELDS[own].site)}
                  slotProps={{ htmlInput: { spellCheck: false } }}
                />
                <SecretKeyField
                  id={`gl-spam-${own}-secret-key`}
                  saved={settings[FIELDS[own].key].hasSecretKey}
                  keys={draft[FIELDS[own].key]}
                  help={FIELDS[own].secretHelp}
                  error={errors[FIELDS[own].secret]}
                  onChange={change => setKeys(own, change)}
                  inputRef={inputRef(FIELDS[own].secret)}
                />
                {own === 'recaptcha_v3' && (
                  <TextField
                    fullWidth
                    id="gl-spam-recaptcha-min-score"
                    type="number"
                    label="Minimum score"
                    value={draft.minScore}
                    onChange={e =>
                      setDraft({ ...draft, minScore: e.target.value })
                    }
                    error={Boolean(errors[SCORE_FIELD])}
                    helperText={
                      errors[SCORE_FIELD] ||
                      'Enter the minimum threshold for reCAPTCHA v3, from 0.0 to 1.0. 1.0 is very likely a good interaction, 0.0 is very likely a bot. The default is 0.5.'
                    }
                    inputRef={inputRef(SCORE_FIELD)}
                    slotProps={{
                      htmlInput: {
                        min: 0,
                        max: 1,
                        step: 0.1,
                        inputMode: 'decimal',
                      },
                    }}
                  />
                )}
              </Stack>
            )}

            <Typography variant="caption" color="text.secondary">
              The spam check you choose runs on your site when a visitor uses a
              GRO form. Mention it in your privacy policy.
            </Typography>

            {notes.map(note => (
              <Alert key={note} severity="info">
                {note}
              </Alert>
            ))}

            <LoadingButton
              variant="contained"
              onClick={handleSave}
              loading={saving}
              fullWidth
              size="small"
            >
              Save Spam Protection
            </LoadingButton>
          </>
        ) : loadFailed ? (
          <Alert severity="error">
            The spam protection settings could not be loaded. Reload the page to
            try again.
          </Alert>
        ) : (
          <Box display="flex" justifyContent="center">
            <CircularProgress
              size={24}
              aria-label="Loading spam protection settings"
            />
          </Box>
        )}
      </Stack>
    </Section>
  );
};
