<?php

namespace App\Actions\Recipes;

use App\Ai\Agents\RecipeExtractor;
use App\Models\Recipe;
use App\Models\User;
use App\Support\Http\SafeFetcher;
use App\Support\Media\ImageProcessor;
use App\Support\Recipes\RecipeHtmlStripper;
use RuntimeException;

final class ImportRecipeFromUrl
{
    private const USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/121.0.0.0 Safari/537.36';

    private const MAX_PAGE_BYTES = 10 * 1024 * 1024;

    private const MAX_IMAGE_BYTES = 20 * 1024 * 1024;

    public function __construct(
        private RecipeExtractor $extractor,
        private PersistExtractedRecipe $persister,
        private ImageProcessor $imageProcessor,
        private SafeFetcher $fetcher,
    ) {}

    public function handle(User $user, string $url): Recipe
    {
        $html = $this->fetchHtml($url);
        $stripped = RecipeHtmlStripper::strip($html);

        if ($stripped['text'] === '') {
            throw new RuntimeException('Geen recept content gevonden op deze pagina.');
        }

        $extracted = $this->extractor->prompt($stripped['text']);
        $imageUrl = $extracted['image_url'] ?? $stripped['image_url'];
        $imagePath = $imageUrl ? $this->downloadImage($imageUrl) : null;

        return $this->persister->handle($user, $extracted, $url, $imagePath);
    }

    /**
     * @throws RuntimeException
     */
    private function fetchHtml(string $url): string
    {
        return $this->fetcher->get($url, [
            'User-Agent' => self::USER_AGENT,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'nl-NL,nl;q=0.9,en;q=0.8',
            'Accept-Encoding' => 'gzip, deflate, br',
            'Sec-Fetch-Dest' => 'document',
            'Sec-Fetch-Mode' => 'navigate',
            'Sec-Fetch-Site' => 'none',
            'Upgrade-Insecure-Requests' => '1',
        ], self::MAX_PAGE_BYTES);
    }

    private function downloadImage(string $url): ?string
    {
        try {
            $bytes = $this->fetcher->get($url, ['User-Agent' => self::USER_AGENT], self::MAX_IMAGE_BYTES);
        } catch (RuntimeException) {
            return null;
        }

        return $this->imageProcessor->processBytes($bytes);
    }
}
