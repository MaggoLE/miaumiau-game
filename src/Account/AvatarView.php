<?php

namespace App\Account;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Twig\Attribute\AsTwigFunction;

/**
 * Tells the templates how to show an avatar: an uploaded image, a cat of the builder, or the guest symbol.
 */
final readonly class AvatarView
{
    public function __construct(
        #[Autowire(param: 'app.avatar_url')]
        private string $avatarUrl,
    ) {
    }

    /**
     * @return array{kind: 'image', url: string}|array{kind: 'cat', cat: Avatar}
     */
    #[AsTwigFunction('user_avatar')]
    public function forUser(User $user): array
    {
        $image = $user->shownAvatarImage();

        return null === $image
            ? ['kind' => 'cat', 'cat' => $user->getAvatar()]
            : ['kind' => 'image', 'url' => $this->imageUrl($image)];
    }

    /**
     * The URL of an uploaded image, also of one that is not shown because the upload is no longer allowed.
     */
    #[AsTwigFunction('avatar_image_url')]
    public function imageUrl(string $name): string
    {
        return $this->avatarUrl.'/'.$name;
    }

    /**
     * @return array{kind: 'cat', cat: Avatar}
     */
    public function forBot(string $name): array
    {
        return ['kind' => 'cat', 'cat' => Avatar::fromSeed($name)];
    }

    /**
     * @return array{kind: 'guest'}
     */
    public function forGuest(): array
    {
        return ['kind' => 'guest'];
    }
}
