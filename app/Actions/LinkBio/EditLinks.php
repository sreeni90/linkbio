<?php

namespace App\Actions\LinkBio;

use App\Models\Link;
use App\Models\Profile;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\LinkBio\Destination;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Every link change edits the draft only, inside a transaction that holds the
 * profile row, so concurrent editors cannot interleave positions. Links are
 * always loaded through their profile: a key from another profile is refused.
 */
class EditLinks
{
    /**
     * Replace the whole ordered list (PUT /links). Entries carry the key of an
     * existing link of this profile, or no key for a new one. Missing keys are
     * removed. Any invalid entry rejects the whole request.
     *
     * @param  list<array{key?: ?string, kind?: string, label: string, destination: string, enabled?: bool}>  $entries
     */
    public function replace(User $actor, Profile $profile, array $entries): Profile
    {
        $max = (int) config('linkbio.max_links');
        if (count($entries) > $max) {
            throw ValidationException::withMessages(['links' => "A profile can hold at most $max links."]);
        }

        return $this->locked($actor, $profile, 'links.replaced', function (Profile $locked, Collection $existing) use ($entries) {
            $clean = [];
            $seen = [];
            foreach (array_values($entries) as $i => $entry) {
                if (! is_array($entry)) {
                    throw ValidationException::withMessages(["links.$i" => 'Each link needs a label and an address.']);
                }
                $key = $entry['key'] ?? null;
                if ($key !== null && $key !== '') {
                    if (! is_string($key) || ! $existing->has($key) || isset($seen[$key])) {
                        throw ValidationException::withMessages(["links.$i.key" => 'This link does not belong to this profile.']);
                    }
                    $seen[$key] = true;
                }
                $clean[] = ['key' => $key ?: null] + $this->validEntry($entry, "links.$i.");
            }

            $existing->except(array_keys($seen))->each->delete();
            foreach ($clean as $position => $entry) {
                $values = ['kind' => $entry['kind'], 'label' => $entry['label'], 'destination' => $entry['destination'], 'enabled' => $entry['enabled'], 'position' => $position];
                if ($entry['key']) {
                    $existing[$entry['key']]->fill($values)->save();
                } else {
                    $locked->links()->create($values + ['stable_key' => $this->newKey($locked)]);
                }
            }
        });
    }

    /** @param array{kind?: string, label: string, destination: string, enabled?: bool} $entry */
    public function add(User $actor, Profile $profile, array $entry): Link
    {
        $link = null;
        $this->locked($actor, $profile, 'link.added', function (Profile $locked, Collection $existing) use ($entry, &$link) {
            $max = (int) config('linkbio.max_links');
            if ($existing->count() >= $max) {
                throw ValidationException::withMessages(['label' => "A profile can hold at most $max links."]);
            }
            $values = $this->validEntry($entry);
            $link = $locked->links()->create($values + [
                'stable_key' => $this->newKey($locked),
                'position' => $existing->count(),
            ]);
        });

        return $link;
    }

    /** @param array{kind?: string, label: string, destination: string, enabled?: bool} $entry */
    public function update(User $actor, Profile $profile, string $key, array $entry): Profile
    {
        return $this->locked($actor, $profile, 'link.updated', function (Profile $locked, Collection $existing) use ($key, $entry) {
            $link = $this->find($existing, $key);
            $link->fill($this->validEntry($entry + ['enabled' => $link->enabled]))->save();
        });
    }

    public function toggle(User $actor, Profile $profile, string $key): Profile
    {
        return $this->locked($actor, $profile, 'link.toggled', function (Profile $locked, Collection $existing) use ($key) {
            $link = $this->find($existing, $key);
            $link->forceFill(['enabled' => ! $link->enabled])->save();
        });
    }

    public function delete(User $actor, Profile $profile, string $key): Profile
    {
        return $this->locked($actor, $profile, 'link.deleted', function (Profile $locked, Collection $existing) use ($key) {
            $this->find($existing, $key)->delete();
            $this->renumber($existing->except($key)->values());
        });
    }

    /** Move a link to a zero-based position (drag and drop, or the move buttons). */
    public function move(User $actor, Profile $profile, string $key, int $position): Profile
    {
        return $this->locked($actor, $profile, 'links.reordered', function (Profile $locked, Collection $existing) use ($key, $position) {
            $link = $this->find($existing, $key);
            $order = $existing->except($key)->values();
            $position = max(0, min($position, $order->count()));
            $order->splice($position, 0, [$link]);
            $this->renumber($order);
        });
    }

    public function moveBy(User $actor, Profile $profile, string $key, int $offset): Profile
    {
        $current = $profile->links()->pluck('stable_key')->search($key, true);
        if ($current === false) {
            throw ValidationException::withMessages(['links' => 'This link does not belong to this profile.']);
        }

        return $this->move($actor, $profile, $key, $current + $offset);
    }

    /** @return array{kind: string, label: string, destination: string, enabled: bool} */
    private function validEntry(array $entry, string $prefix = ''): array
    {
        $kind = (string) ($entry['kind'] ?? 'link');
        $label = trim((string) ($entry['label'] ?? ''));
        $destination = trim((string) ($entry['destination'] ?? ''));

        $errors = [];
        if (! in_array($kind, Link::KINDS, true)) {
            $errors[$prefix.'kind'] = 'Choose a link or a social link.';
        }
        if ($label === '' || mb_strlen($label) > 80 || preg_match('/[\x00-\x1f\x7f]/', $label)) {
            $errors[$prefix.'label'] = 'Enter a label of at most 80 characters.';
        }
        if ($error = Destination::error($destination)) {
            $errors[$prefix.'destination'] = $error;
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['kind' => $kind, 'label' => $label, 'destination' => $destination, 'enabled' => filter_var($entry['enabled'] ?? true, FILTER_VALIDATE_BOOLEAN)];
    }

    private function find(Collection $existing, string $key): Link
    {
        return $existing->get($key) ?? throw ValidationException::withMessages(['links' => 'This link does not belong to this profile.']);
    }

    private function renumber(Collection $order): void
    {
        foreach ($order->values() as $position => $link) {
            if ($link->position !== $position) {
                $link->forceFill(['position' => $position])->save();
            }
        }
    }

    private function newKey(Profile $profile): string
    {
        do {
            $key = Str::lower(Str::random(8));
        } while (! ctype_alnum($key) || $profile->links()->where('stable_key', $key)->exists());

        return $key;
    }

    /** Run a change with the profile row locked and its links keyed by stable key. */
    private function locked(User $actor, Profile $profile, string $event, Closure $change): Profile
    {
        return DB::transaction(function () use ($actor, $profile, $event, $change) {
            $locked = Profile::query()->lockForUpdate()->findOrFail($profile->getKey());
            // A plain collection: Eloquent's except() and only() match primary keys, not these stable keys.
            $existing = $locked->links()->get()->keyBy('stable_key')->toBase();

            $change($locked, $existing);

            $locked->draft_revision++;
            $locked->save();
            ActivityLogger::record($locked->workspace, $actor, $event, $locked, ['count' => $locked->links()->count()]);
            $profile->setRawAttributes($locked->getAttributes(), true);
            $profile->unsetRelation('links');

            return $profile;
        });
    }
}
