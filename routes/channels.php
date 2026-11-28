<?php

use App\Broadcasting\ChatChannelBroadcast;
use App\Broadcasting\ConversationChannel;
use App\Broadcasting\ThreadChannel;
use App\Broadcasting\UserChannel;
use Illuminate\Support\Facades\Broadcast;

/*
 * Private channels. Each one is authorised with the same rules as the
 * page it belongs to, so a live update never reaches someone who could
 * not open the page itself. Add new channels the same way: a class in
 * app/Broadcasting with a join() method, and a test.
 */

Broadcast::channel('App.Models.User.{id}', UserChannel::class);
Broadcast::channel('forums.thread.{thread}', ThreadChannel::class);
Broadcast::channel('messages.conversation.{conversation}', ConversationChannel::class);
Broadcast::channel('chat.channel.{channel}', ChatChannelBroadcast::class);
