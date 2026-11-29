<?php

declare(strict_types=1);

namespace App\Domain\CQRS\Command\Cms;

use App\Application\Dto\Cms\SavedPage;
use App\Domain\Cms\InvalidPageContent;
use App\Domain\Cms\PageRevisionNotRestorable;
use App\Domain\Cms\RevisionStatus;
use App\Domain\CQRS\Cms\PageRevisions;
use App\Domain\CQRS\Cms\PageWriter;
use App\Infrastructure\Models\Page;
use App\Infrastructure\Models\PageRevision;
use Esoul\Cqrs\Attributes\HandlesCommand;
use Esoul\Cqrs\Contracts\CommandHandlerInterface;
use Esoul\Cqrs\Contracts\CommandInterface;
use Illuminate\Database\ConnectionInterface;
use LogicException;

#[HandlesCommand(ApprovePageRevisionCommand::class)]
final readonly class ApprovePageRevisionCommandHandler implements CommandHandlerInterface
{
    public function __construct(
        private ConnectionInterface $db,
        private PageWriter $writer,
        private PageRevisions $revisions,
    ) {}

    /**
     * @throws InvalidPageContent
     * @throws PageRevisionNotRestorable
     */
    public function handle(CommandInterface $command): SavedPage
    {
        if ( ! $command instanceof ApprovePageRevisionCommand) {
            throw new LogicException('Unsupported command: ' . $command::class);
        }

        return $this->db->transaction(function () use ($command): SavedPage {
            $revision = PageRevision::query()->lockForUpdate()->findOrFail($command->revisionId);

            if ($revision->status !== RevisionStatus::Pending) {
                throw new PageRevisionNotRestorable('This revision does not wait for approval any more.');
            }

            $page = Page::withTrashed()->lockForUpdate()->findOrFail($revision->page_id);

            if ($page->trashed()) {
                throw new PageRevisionNotRestorable('The page of this revision is deleted.');
            }

            $this->revisions->assertSlugAvailable($revision);

            $this->writer->apply($page, $revision->only(PageRevisions::PROPOSABLE));

            // The pending row becomes the history entry of the change: the whole page as it is now, from now on.
            $revision->fill([...$page->only(PageRevisions::SNAPSHOT), 'status' => RevisionStatus::Applied, 'decided_by' => $command->decider->id]);
            $revision->created_at = now();
            $revision->save();

            return new SavedPage($page->id, $revision->id);
        });
    }
}
