<?php

/*
 * Author Louis Perez
 * Created on 22-12-2026-17h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Actions\Goods\ProductDevelopment;

use App\Actions\Goods\ProductDevelopment\Design\ProductDevelopmentArtworks;
use App\Actions\Goods\ProductDevelopment\Recipe\ProductDevelopmentRecipes;
use App\Enums\Goods\ProductDevelopment\ProductDevelopmentDesignRoundEnum;
use App\Enums\SysAdmin\User\UserNotificationEnum;
use App\Models\Goods\ProductDevelopment;
use App\Models\Goods\ProductDevelopmentArtwork;
use App\Models\Goods\ProductDevelopmentComment;
use App\Models\Goods\ProductDevelopmentDesignRound;
use App\Models\Goods\ProductDevelopmentSample;
use App\Models\SysAdmin\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Tells the people a comment concerns, each once and for the strongest reason: they are tagged, they take part in the
 * thread it answers, or it is about work they submitted. A general comment that tags nobody goes to the owner. The
 * author is never told, nor anyone who cannot see the development.
 */
class NotifyProductDevelopmentComment
{
    use AsAction;

    /**
     * @param iterable<User> $alreadyTold people another notification about the same action already reached
     */
    public function handle(ProductDevelopmentComment $comment, User $author, iterable $alreadyTold = []): void
    {
        $productDevelopment = $comment->productDevelopment;
        $told               = collect($alreadyTold)->filter()->pluck('id')->push($author->id);

        $name     = $author->chatName();
        $subject  = $this->subject($comment);
        $tagged   = User::whereIn('id', $comment->mentions)->get();
        $isReply  = (bool) $comment->parent_id;
        $involved = match (true) {
            $isReply              => $this->threadPeople($comment),
            (bool) $comment->model => $this->submitterOrDiscussion($comment, $author),
            $tagged->isEmpty()    => collect([$productDevelopment->owner]),
            default               => collect(),
        };

        $this->tell($comment, $tagged, $told, UserNotificationEnum::PRODUCT_DEVELOPMENT_MENTION, __(':name mentioned you on :subject', ['name' => $name, 'subject' => $subject]));
        $this->tell($comment, $involved, $told->merge($tagged->pluck('id')), UserNotificationEnum::PRODUCT_DEVELOPMENT_COMMENT, $isReply
            ? __(':name replied on :subject', ['name' => $name, 'subject' => $subject])
            : __(':name commented on :subject', ['name' => $name, 'subject' => $subject]));
    }

    /**
     * The active people tagged in a text by username or nickname, in any case, who can see the development.
     *
     * @return Collection<int, User>
     */
    public function mentionedUsers(ProductDevelopment $productDevelopment, ?string $body, User $author): Collection
    {
        preg_match_all('/(?<![\pL\pN._-])@([\pL\pN._-]{2,})/u', (string) $body, $matches);
        $handles = collect($matches[1])->map(fn (string $handle) => mb_strtolower(rtrim($handle, '.')))->unique()->values();

        if ($handles->isEmpty()) {
            return collect();
        }

        return $this->thoseWhoCanSee($productDevelopment, User::where('group_id', $productDevelopment->group_id)
            ->where('id', '!=', $author->id)
            ->where(fn ($query) => $query->whereIn(DB::raw('lower(username)'), $handles)->orWhereIn(DB::raw('lower(nickname)'), $handles))
            ->get());
    }

    /**
     * @param Collection<int, User|null> $users
     * @param Collection<int, int>       $told
     */
    private function tell(ProductDevelopmentComment $comment, Collection $users, Collection $told, UserNotificationEnum $event, string $title): void
    {
        $productDevelopment = $comment->productDevelopment;

        NotifyProductDevelopmentUsers::run(
            $productDevelopment,
            $this->thoseWhoCanSee($productDevelopment, $users->filter()->unique('id')->whereNotIn('id', $told)),
            $event,
            $title,
            $comment->body !== '' ? Str::limit($comment->body, 140) : __('Sent an attachment'),
            url: $this->link($comment),
        );
    }

    /**
     * @param Collection<int, User> $users
     *
     * @return Collection<int, User>
     */
    private function thoseWhoCanSee(ProductDevelopment $productDevelopment, Collection $users): Collection
    {
        $access = new ProductDevelopmentAccess();

        return $users->filter(fn (User $user) => $user->status && $access->canView($user, $productDevelopment))->values();
    }

    /**
     * @return Collection<int, User>
     */
    private function threadPeople(ProductDevelopmentComment $comment): Collection
    {
        $thread = $comment->productDevelopment->comments()
            ->where(fn ($query) => $query->where('id', $comment->parent_id)->orWhere('parent_id', $comment->parent_id))
            ->where('id', '!=', $comment->id)
            ->get(['id', 'user_id', 'mentions']);

        return User::whereIn('id', $thread->pluck('user_id')->merge($thread->pluck('mentions')->flatten())->unique())->get();
    }

    /**
     * Whoever submitted the artwork, design version or trial run, or the owner when nobody is recorded. When they are the
     * one writing, it answers the people who commented on it before: a comment is often the answer instead of a reply.
     *
     * @return Collection<int, User|null>
     */
    private function submitterOrDiscussion(ProductDevelopmentComment $comment, User $author): Collection
    {
        $submitter = match (true) {
            $comment->model instanceof ProductDevelopmentArtwork     => $comment->model->updatedBy,
            $comment->model instanceof ProductDevelopmentDesignRound => $comment->model->submittedBy,
            $comment->model instanceof ProductDevelopmentSample      => $comment->model->madeBy,
            default                                                  => null,
        } ?? $comment->productDevelopment->owner;

        if ($submitter?->id !== $author->id) {
            return collect([$submitter]);
        }

        return User::whereIn('id', $comment->productDevelopment->comments()
            ->where('model_type', $comment->model_type)
            ->where('model_id', $comment->model_id)
            ->select('user_id'))->get();
    }

    private function subject(ProductDevelopmentComment $comment): string
    {
        $code  = $comment->productDevelopment->code;
        $label = match (true) {
            $comment->model instanceof ProductDevelopmentArtwork     => ProductDevelopmentArtworks::label($comment->model),
            $comment->model instanceof ProductDevelopmentDesignRound => ProductDevelopmentDesignRoundEnum::labels()[$comment->model->round->value].' v'.$comment->model->version,
            $comment->model instanceof ProductDevelopmentSample      => ProductDevelopmentRecipes::label($comment->model),
            default                                                  => null,
        };

        return $label ? __(':item of :code', ['item' => $label, 'code' => $code]) : $code;
    }

    /**
     * Opens the page with the comment's own discussion open and the comment in view.
     */
    private function link(ProductDevelopmentComment $comment): string
    {
        $slug = $comment->productDevelopment->slug;

        return match (true) {
            $comment->model instanceof ProductDevelopmentArtwork     => route('grp.product_developments.show', ['productDevelopment' => $slug, 'tab' => 'design', 'artwork' => $comment->model_id, 'comment' => $comment->id]),
            $comment->model instanceof ProductDevelopmentSample      => route('grp.product_developments.show', ['productDevelopment' => $slug, 'tab' => 'formulation', 'sample' => $comment->model_id, 'comment' => $comment->id]),
            $comment->model instanceof ProductDevelopmentDesignRound => route('grp.product_developments.design', ['productDevelopment' => $slug, 'round' => $comment->model->round->value, 'version' => $comment->model->version, 'comment' => $comment->id]),
            default                                                  => route('grp.product_developments.show', ['productDevelopment' => $slug, 'comment' => $comment->id]),
        };
    }
}
