<?php

namespace App\Livewire\Profiles;

use App\Actions\LinkBio\EditLinks;
use App\Livewire\Concerns\BelongsToWorkspace;
use App\Models\Link;
use App\Models\Profile;
use App\Support\LinkBio\Schedule;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The ordered link list. Every change is saved to the draft at once, so the
 * order survives a refresh; visitors see it only after publishing.
 */
class Links extends Component
{
    use AuthorizesRequests, BelongsToWorkspace;

    #[Locked]
    public int $profileId;

    public string $label = '';

    public string $destination = '';

    public string $kind = 'link';

    public ?string $editing = null;

    public string $editLabel = '';

    public string $editDestination = '';

    public string $editKind = 'link';

    /** Timed link window, as datetime-local values in the workspace time zone. Empty means no limit. */
    public string $editStartsAt = '';

    public string $editEndsAt = '';

    public ?string $status = null;

    public function mount(int $workspaceId, int $profileId): void
    {
        $this->workspaceId = $workspaceId;
        $this->profileId = $profileId;
        $this->authorize('update', $this->profile());
    }

    /** Loaded through the workspace on every request: a foreign or deleted profile is a 404. */
    protected function profile(): Profile
    {
        return $this->workspace()->profiles()->whereKey($this->profileId)->firstOrFail();
    }

    protected function editable(): Profile
    {
        $profile = $this->profile();
        $this->authorize('update', $profile);

        return $profile;
    }

    public function add(EditLinks $edit): void
    {
        $edit->add(auth()->user(), $this->editable(), [
            'kind' => $this->kind, 'label' => $this->label, 'destination' => $this->destination,
        ]);
        $this->reset('label', 'destination', 'kind');
        $this->announce('Link added to the draft.');
    }

    public function startEdit(string $key): void
    {
        $link = $this->editable()->links()->where('stable_key', $key)->firstOrFail();
        $this->editing = $link->stable_key;
        $this->editLabel = $link->label;
        $this->editDestination = $link->destination;
        $this->editKind = $link->kind;
        $timezone = $this->timezone();
        $this->editStartsAt = Schedule::inputValue($link->starts_at, $timezone);
        $this->editEndsAt = Schedule::inputValue($link->ends_at, $timezone);
    }

    private function timezone(): string
    {
        return $this->workspace()->timezone ?: 'UTC';
    }

    public function cancelEdit(): void
    {
        $this->reset('editing', 'editLabel', 'editDestination', 'editKind', 'editStartsAt', 'editEndsAt');
    }

    public function saveEdit(EditLinks $edit): void
    {
        if ($this->editing === null) {
            return;
        }
        try {
            $edit->update(auth()->user(), $this->editable(), $this->editing, [
                'kind' => $this->editKind, 'label' => $this->editLabel, 'destination' => $this->editDestination,
                'starts_at' => $this->editStartsAt, 'ends_at' => $this->editEndsAt,
            ]);
        } catch (ValidationException $e) {
            // Show errors next to the edit fields.
            throw ValidationException::withMessages(collect($e->errors())
                ->mapWithKeys(fn ($messages, $field) => ['edit'.Str::studly($field) => $messages])->all());
        }
        $this->cancelEdit();
        $this->announce('Link saved to the draft.');
    }

    public function toggle(string $key, EditLinks $edit): void
    {
        $edit->toggle(auth()->user(), $this->editable(), $key);
        $this->announce('Visibility changed in the draft.');
    }

    public function moveUp(string $key, EditLinks $edit): void
    {
        $edit->moveBy(auth()->user(), $this->editable(), $key, -1);
        $this->announce('Moved up.');
    }

    public function moveDown(string $key, EditLinks $edit): void
    {
        $edit->moveBy(auth()->user(), $this->editable(), $key, 1);
        $this->announce('Moved down.');
    }

    /** wire:sort handler: the dragged link's key and its new zero-based position. */
    public function sort(string $key, int $position, EditLinks $edit): void
    {
        $edit->move(auth()->user(), $this->editable(), $key, $position);
        $this->announce('Order saved to the draft.');
    }

    public function remove(string $key, EditLinks $edit): void
    {
        $edit->delete(auth()->user(), $this->editable(), $key);
        $this->announce('Link removed from the draft.');
    }

    private function announce(string $message): void
    {
        $this->status = $message;
        $this->dispatch('draft-changed');
    }

    public function render()
    {
        $profile = $this->profile();

        return view('livewire.profiles.links', [
            'links' => $profile->links()->get(),
            'max' => (int) config('linkbio.max_links'),
            'kinds' => Link::KINDS,
            'timezone' => $this->timezone(),
        ]);
    }
}
