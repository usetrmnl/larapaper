<?php

namespace App\Ai\Tools;

use App\Mcp\Tools\AddPlaylistItemTool;
use App\Mcp\Tools\CreatePlaylistTool;
use App\Mcp\Tools\DeletePlaylistTool;
use App\Mcp\Tools\DeleteRecipeTool;
use App\Mcp\Tools\InstallCatalogRecipeTool;
use App\Mcp\Tools\RemovePlaylistItemTool;
use App\Mcp\Tools\UpdatePlaylistItemTool;
use App\Mcp\Tools\UpdatePlaylistTool;
use Laravel\Ai\Approvals\Approval;
use Laravel\Ai\Tools\McpServerTool;
use Laravel\Ai\Tools\Request;

/**
 * Exposes a LaraPaper MCP tool to the assistant, asking the user before any tool that changes data runs.
 */
class AssistantMcpTool extends McpServerTool
{
    /**
     * Determine whether the tool needs approval for the given request.
     */
    protected function needsApproval(Request $request): Approval|bool
    {
        if ($this->annotations()['readOnlyHint'] ?? false) {
            return false;
        }

        return Approval::required(match (true) {
            $this->tool instanceof DeleteRecipeTool => __('This will permanently delete your recipe.'),
            $this->tool instanceof InstallCatalogRecipeTool => __('This will install a recipe from the catalog.'),
            $this->tool instanceof DeletePlaylistTool => __('This will permanently delete the playlist and its items.'),
            $this->tool instanceof RemovePlaylistItemTool => __('This will remove the item from the playlist.'),
            $this->tool instanceof CreatePlaylistTool,
            $this->tool instanceof UpdatePlaylistTool,
            $this->tool instanceof AddPlaylistItemTool,
            $this->tool instanceof UpdatePlaylistItemTool => __('This will change your playlist.'),
            default => __('This will change your recipe.'),
        });
    }
}
