-- Otonus Events: the live room (one room per event). Only the "room" edge function reads and writes
-- these tables (service role); row level security is on with no policies, so the public key can't touch them.
create table if not exists public.events (
  id uuid primary key default gen_random_uuid(),
  slug text not null unique check (slug ~ '^[a-z0-9-]{3,40}$'),
  title text not null,
  starts_at timestamptz,
  state text not null default 'open' check (state in ('open', 'view', 'closed')),
  org_hash text not null default '',          -- sha256 of the organiser link code; never the code itself
  created_at timestamptz not null default now()
);
create table if not exists public.guests (
  id uuid primary key default gen_random_uuid(),
  event_id uuid not null references public.events(id) on delete cascade,
  name text not null check (char_length(name) between 1 and 60),
  token_hash text not null unique,            -- sha256 of the token kept on the guest's phone
  created_at timestamptz not null default now()
);
create index if not exists guests_event on public.guests(event_id);
create table if not exists public.items (
  id uuid primary key default gen_random_uuid(),
  event_id uuid not null references public.events(id) on delete cascade,
  guest_id uuid not null references public.guests(id) on delete cascade,
  kind text not null check (kind in ('photo', 'video', 'voice', 'text')),
  body text not null default '' check (char_length(body) <= 1500),
  full_key text not null default '',          -- R2 object key (photo, voice)
  thumb_key text not null default '',         -- R2 object key (photo thumbnail, video poster)
  video_id text not null default '',          -- Bunny Stream video GUID
  mime text not null default '',
  bytes bigint not null default 0,
  w int not null default 0, h int not null default 0, sec real not null default 0,
  status text not null default 'uploading' check (status in ('uploading', 'ready', 'processing', 'failed', 'hidden')),
  created_at timestamptz not null default now(),
  ready_at timestamptz
);
-- The feed reads newest first, page by page.
create index if not exists items_feed on public.items(event_id, ready_at desc) where status in ('ready', 'processing');
create index if not exists items_guest on public.items(guest_id, created_at desc);
alter table public.events enable row level security;
alter table public.guests enable row level security;
alter table public.items enable row level security;
