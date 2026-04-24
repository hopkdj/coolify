<?php

namespace App\Livewire\Server;

use App\Models\Server;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Component;

class DockerImages extends Component
{
    use AuthorizesRequests;

    public Server $server;

    public array $parameters = [];

    public array $images = [];

    public bool $isLoading = false;

    public ?string $selectedImage = null;

    public ?string $deleteConfirmation = null;

    public function mount(string $server_uuid)
    {
        try {
            $this->server = Server::ownedByCurrentTeam()->whereUuid($server_uuid)->firstOrFail();
            $this->parameters = get_route_parameters();
            $this->loadImages();
        } catch (\Throwable) {
            return redirect()->route('server.index');
        }
    }

    #[Computed]
    public function totalSize(): string
    {
        $totalBytes = array_sum(array_map(fn($img) => (int) data_get($img, 'SizeBytes', 0), $this->images));

        if ($totalBytes >= 1_073_741_824) {
            return round($totalBytes / 1_073_741_824, 2) . ' GB';
        }

        if ($totalBytes >= 1_048_576) {
            return round($totalBytes / 1_048_576, 2) . ' MB';
        }

        return round($totalBytes / 1024, 2) . ' KB';
    }

    #[Computed]
    public function totalImages(): int
    {
        return count($this->images);
    }

    #[Computed]
    public function danglingImages(): array
    {
        return array_filter($this->images, fn($img) => $this->isDangling($img));
    }

    public function loadImages()
    {
        try {
            $this->authorize('view', $this->server);
            $this->isLoading = true;

            $output = instant_remote_process([
                "docker images --format '{{json .}}' --no-trunc",
            ], $this->server);

            $this->images = [];
            if (!empty($output)) {
                foreach (explode("\n", trim($output)) as $line) {
                    if (empty($line)) {
                        continue;
                    }
                    $image = json_decode($line, true);
                    if ($image) {
                        // Parse size to bytes for sorting
                        $sizeStr = data_get($image, 'Size', '0B');
                        $sizeBytes = $this->parseSizeToBytes($sizeStr);
                        $image['SizeBytes'] = $sizeBytes;
                        $image['IsDangling'] = $this->isDanglingRaw($image);
                        $this->images[] = $image;
                    }
                }
            }

            // Sort by size descending
            usort($this->images, fn($a, $b) => ($b['SizeBytes'] ?? 0) <=> ($a['SizeBytes'] ?? 0));

            $this->dispatch('success', 'Docker images loaded successfully.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        } finally {
            $this->isLoading = false;
        }
    }

    public function deleteImage(string $imageId)
    {
        try {
            $this->authorize('update', $this->server);

            if ($this->deleteConfirmation !== $imageId) {
                $this->selectedImage = $imageId;
                $this->dispatch('warning', 'Please confirm by typing the image ID and clicking Delete.');

                return;
            }

            $output = instant_remote_process([
                'docker rmi ' . escapeshellarg($imageId) . ' 2>&1',
            ], $this->server, false);

            $this->loadImages();
            $this->selectedImage = null;
            $this->deleteConfirmation = null;
            $this->dispatch('success', 'Image deleted successfully.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function pruneUnused()
    {
        try {
            $this->authorize('update', $this->server);

            $output = instant_remote_process([
                'docker image prune -f 2>&1',
            ], $this->server, false);

            $this->loadImages();
            $this->dispatch('success', 'Unused images pruned successfully.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    public function deleteAllUnused()
    {
        try {
            $this->authorize('update', $this->server);

            $output = instant_remote_process([
                'docker image prune -a -f 2>&1',
            ], $this->server, false);

            $this->loadImages();
            $this->dispatch('success', 'All unused images removed successfully.');
        } catch (\Throwable $e) {
            return handleError($e, $this);
        }
    }

    protected function parseSizeToBytes(string $size): int
    {
        $size = trim(strtoupper($size));
        $number = (float) preg_replace('/[^0-9.]/', '', $size);

        if (str_contains($size, 'GB')) {
            return (int) ($number * 1_073_741_824);
        }
        if (str_contains($size, 'MB')) {
            return (int) ($number * 1_048_576);
        }
        if (str_contains($size, 'KB')) {
            return (int) ($number * 1024);
        }
        if (str_contains($size, 'B')) {
            return (int) $number;
        }

        return (int) $number;
    }

    protected function isDanglingRaw(array $image): bool
    {
        $repository = data_get($image, 'Repository', '');
        $tag = data_get($image, 'Tag', '');

        return $repository === '<none>' || $tag === '<none>';
    }

    protected function isDangling(array $image): bool
    {
        return data_get($image, 'IsDangling', false);
    }

    public function render()
    {
        return view('livewire.server.docker-images');
    }
}
