-- DogPic database. Paste all of this into Supabase → SQL Editor → New query → Run.
-- Safe to run more than once.

-- ============ Tables ============
create table if not exists public.profiles (
  id uuid primary key references auth.users (id) on delete cascade,
  username text not null unique check (username ~ '^[a-z0-9_]{3,20}$'),
  created_at timestamptz not null default now()
);

create table if not exists public.posts (
  id bigint generated always as identity primary key,
  user_id uuid not null default auth.uid() references public.profiles (id) on delete cascade,
  image_path text not null,
  dog_name text not null check (char_length(dog_name) between 1 and 40),
  breed text not null check (char_length(breed) between 1 and 60),
  caption text not null default '' check (char_length(caption) <= 300),
  challenge_date date,
  like_count integer not null default 0,
  comment_count integer not null default 0,
  created_at timestamptz not null default now()
);
create index if not exists posts_created_idx on public.posts (created_at desc);
create index if not exists posts_likes_idx on public.posts (like_count desc, created_at desc);
create index if not exists posts_breed_idx on public.posts (breed, created_at desc);
create index if not exists posts_user_idx on public.posts (user_id, created_at desc);
create index if not exists posts_challenge_idx on public.posts (challenge_date, like_count desc) where challenge_date is not null;

create table if not exists public.likes (
  post_id bigint not null references public.posts (id) on delete cascade,
  user_id uuid not null default auth.uid() references public.profiles (id) on delete cascade,
  created_at timestamptz not null default now(),
  primary key (post_id, user_id)
);
create index if not exists likes_user_idx on public.likes (user_id);

create table if not exists public.comments (
  id bigint generated always as identity primary key,
  post_id bigint not null references public.posts (id) on delete cascade,
  user_id uuid not null default auth.uid() references public.profiles (id) on delete cascade,
  body text not null check (char_length(body) between 1 and 500),
  created_at timestamptz not null default now()
);
create index if not exists comments_post_idx on public.comments (post_id, created_at);
create index if not exists comments_user_idx on public.comments (user_id);

-- Reports land here. Review them in Table Editor → reports, and delete bad posts from there.
create table if not exists public.reports (
  id bigint generated always as identity primary key,
  post_id bigint not null references public.posts (id) on delete cascade,
  user_id uuid not null default auth.uid() references public.profiles (id) on delete cascade,
  reason text not null check (char_length(reason) <= 200),
  created_at timestamptz not null default now(),
  unique (post_id, user_id)
);

-- ============ Server-side rules ============
-- New posts always start at 0 likes/comments, get the server's time, and can only
-- enter *today's* challenge. Stops people faking counts or back-dating entries.
create or replace function public.posts_before_insert() returns trigger
language plpgsql set search_path = public as $$
begin
  new.like_count := 0;
  new.comment_count := 0;
  new.created_at := now();
  if new.challenge_date is not null then
    new.challenge_date := (now() at time zone 'utc')::date;
  end if;
  return new;
end $$;
drop trigger if exists posts_before_insert on public.posts;
create trigger posts_before_insert before insert on public.posts
  for each row execute function public.posts_before_insert();

-- Keep like_count / comment_count in step (security definer so it can update anyone's post).
create or replace function public.bump_counts() returns trigger
language plpgsql security definer set search_path = public as $$
declare
  col text := case when tg_table_name = 'likes' then 'like_count' else 'comment_count' end;
begin
  if tg_op = 'INSERT' then
    execute format('update posts set %I = %I + 1 where id = $1', col, col) using new.post_id;
  else
    execute format('update posts set %I = greatest(%I - 1, 0) where id = $1', col, col) using old.post_id;
  end if;
  return null;
end $$;
drop trigger if exists likes_count on public.likes;
create trigger likes_count after insert or delete on public.likes
  for each row execute function public.bump_counts();
drop trigger if exists comments_count on public.comments;
create trigger comments_count after insert or delete on public.comments
  for each row execute function public.bump_counts();

-- ============ Row-level security ============
alter table public.profiles enable row level security;
alter table public.posts enable row level security;
alter table public.likes enable row level security;
alter table public.comments enable row level security;
alter table public.reports enable row level security;

drop policy if exists "profiles readable" on public.profiles;
create policy "profiles readable" on public.profiles for select using (true);
drop policy if exists "create own profile" on public.profiles;
create policy "create own profile" on public.profiles for insert to authenticated with check (id = auth.uid());

drop policy if exists "posts readable" on public.posts;
create policy "posts readable" on public.posts for select using (true);
drop policy if exists "create own posts" on public.posts;
create policy "create own posts" on public.posts for insert to authenticated with check (user_id = auth.uid());
drop policy if exists "delete own posts" on public.posts;
create policy "delete own posts" on public.posts for delete to authenticated using (user_id = auth.uid());

drop policy if exists "likes readable" on public.likes;
create policy "likes readable" on public.likes for select using (true);
drop policy if exists "like as self" on public.likes;
create policy "like as self" on public.likes for insert to authenticated with check (user_id = auth.uid());
drop policy if exists "unlike as self" on public.likes;
create policy "unlike as self" on public.likes for delete to authenticated using (user_id = auth.uid());

drop policy if exists "comments readable" on public.comments;
create policy "comments readable" on public.comments for select using (true);
drop policy if exists "comment as self" on public.comments;
create policy "comment as self" on public.comments for insert to authenticated with check (user_id = auth.uid());
-- You can delete your own comments, and any comment on your own post.
drop policy if exists "delete own or on own post" on public.comments;
create policy "delete own or on own post" on public.comments for delete to authenticated using (
  user_id = auth.uid()
  or exists (select 1 from public.posts p where p.id = post_id and p.user_id = auth.uid())
);

drop policy if exists "report as self" on public.reports;
create policy "report as self" on public.reports for insert to authenticated with check (user_id = auth.uid());

-- ============ Photo storage ============
insert into storage.buckets (id, name, public, file_size_limit, allowed_mime_types)
values ('photos', 'photos', true, 5242880, array['image/jpeg', 'image/png', 'image/webp'])
on conflict (id) do nothing;

-- Each user may only upload into a folder named after their own user id.
drop policy if exists "upload own photos" on storage.objects;
create policy "upload own photos" on storage.objects for insert to authenticated
  with check (bucket_id = 'photos' and (storage.foldername(name))[1] = auth.uid()::text);
drop policy if exists "delete own photos" on storage.objects;
create policy "delete own photos" on storage.objects for delete to authenticated
  using (bucket_id = 'photos' and owner = auth.uid());
