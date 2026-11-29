import type { FC } from "react";
import { useEffect, useRef } from "react";
import PropTypes from "prop-types";
import { Box, Divider } from "@mui/material";
import type { Message } from "types/Chat";
import { Scrollbar } from "components/core/Scrollbar";
import { ChatMessageAdd } from "components/chat/ChatMessageAdd";
import { ChatMessages } from "components/chat/ChatMessages";
import { ChatThreadToolbar } from "components/chat/ChatThreadToolbar";
import { useChatContext } from "hooks/chat";
import toast from "react-hot-toast";
import { useNavigate } from "react-router-dom";
import { useAuth } from "contexts/jwt-provider";
import { useWebsockets } from "../../../hooks/websockets";
import { sendMessage } from "../../../services/chat.service";

interface ChatThreadProps {
  threadId: string;
}

export const ChatThread: FC<ChatThreadProps> = (props) => {
  const { threadId } = props;
  const navigate = useNavigate();
  const { thread, participants, addMessageToThread, refreshThread } =
    useChatContext();
  const messagesRef = useRef<any>(null);
  const { getAccessTokenSilently } = useAuth();

  const getDetails = async (): Promise<void> => {
    try {
      // @ts-ignore
      /*const threadId: string = dispatch(
        getThread({
          threadId,
        })
      );

      dispatch(
        setActiveThread({
          threadId,
        })
      );
      dispatch(
        markThreadAsSeen({
          threadId,
        })
      );
      
       */
    } catch (err) {
      // If thread key is not a valid key (thread id or contact id)
      // the server throws an error, this means that the user tried a shady route
      // and we redirect them on the home view
      console.error(err);
      navigate(`/dashboard/chat`);
    }
  };

  useEffect(
    () => {
      getDetails();
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [threadId]
  );

  useEffect(() => {
    // Scroll to bottom of the messages after loading the thread
    if (thread?.messages && messagesRef?.current) {
      const scrollElement = messagesRef.current.getScrollElement();

      scrollElement.scrollTop = messagesRef.current.el.scrollHeight;
    }
  }, [thread]);

  const { echo } = useWebsockets();
  const addMessageRef = useRef(addMessageToThread);
  addMessageRef.current = addMessageToThread;
  const realThreadId = thread?.id;

  useEffect(() => {
    if (!echo || !realThreadId) {
      return;
    }

    const channelName = "thread." + realThreadId;

    echo
      .private(channelName)
      .listen("NewMessage", ({ message }: { message: Message }) => {
        addMessageRef.current(message);
      });

    return () => {
      echo.leave(channelName);
    };
  }, [echo, realThreadId]);

  const handleSendMessage = async (body: string): Promise<void> => {
    try {
      const accessToken = await getAccessTokenSilently();
      const response = await sendMessage({ accessToken, threadId, body });

      if (response.error) {
        toast.error(response.error.message);
        return;
      }

      const created = response.data?.message ?? response.data?.data;
      if (created && created.id !== undefined) {
        // Deduped by id against the realtime event.
        addMessageToThread(created as Message);
      } else {
        await refreshThread();
      }
    } catch (e) {
      toast.error("Impossibile inviare il messaggio");
    }
  };

  return (
    <Box
      sx={{
        display: "flex",
        flexDirection: "column",
        flexGrow: 1,
        overflow: "hidden",
      }}
      {...props}
    >
      <ChatThreadToolbar participants={participants} />
      <Box
        sx={{
          backgroundColor: "background.default",
          flexGrow: 1,
          overflow: "hidden",
        }}
      >
        <Scrollbar ref={messagesRef} sx={{ maxHeight: "100%" }}>
          <ChatMessages
            messages={thread?.messages || []}
            participants={thread?.participants || []}
          />
        </Scrollbar>
      </Box>
      <Divider />
      <ChatMessageAdd disabled={false} onSend={handleSendMessage} />
    </Box>
  );
};

ChatThread.propTypes = {
  threadId: PropTypes.string.isRequired,
};
