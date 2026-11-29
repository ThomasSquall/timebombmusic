import { Message, Participant, Thread } from "types/Chat";
import { useCallback, useEffect, useState } from "react";
import { getThreads, getThread, searchContacts } from "services/chat.service";
import { useAuth } from "contexts/jwt-provider";
import { useSearchParams } from "react-router-dom";
import toast from "react-hot-toast";

export type UseChatReturnType = {
  thread?: Thread;
  threads: Thread[];
  participants: Participant[];
  activeThreadId: string;
  searchContacts: typeof searchContacts;
  addMessageToThread: (message: Message) => void;
  refreshThread: () => Promise<void>;
};

export const useChat = (): UseChatReturnType => {
  const [thread, setThread] = useState<Thread>();
  const [threads, setThreads] = useState<Thread[]>([]);
  const [participants, setParticipants] = useState<Participant[]>([]);
  const { getAccessTokenSilently } = useAuth();

  const [searchParams] = useSearchParams();
  const threadId = searchParams.get("threadId");

  const addMessageToThread = useCallback((message: Message) => {
    setThread((current) => {
      if (!current) {
        return current;
      }

      // A message sent (or broadcast) for another thread must not end up in
      // the one currently open, e.g. after switching threads mid-request.
      if (
        message.thread_id !== undefined &&
        message.thread_id !== null &&
        String(message.thread_id) !== String(current.id)
      ) {
        return current;
      }

      const messages = current.messages ?? [];
      if (messages.some((m) => "" + m.id === "" + message.id)) {
        return current;
      }

      return { ...current, messages: [...messages, message] };
    });
  }, []);

  const loadThread = useCallback(
    async (id: string, isCancelled: () => boolean = () => false) => {
      try {
        const accessToken = await getAccessTokenSilently();
        const response = await getThread({ accessToken, threadId: id });

        if (isCancelled()) {
          return;
        }

        if (response.error || !response.data) {
          toast.error(response.error?.message ?? "Impossibile caricare la conversazione");
          setThread(undefined);
          setParticipants([]);
          return;
        }

        const _thread = response.data as Thread;
        setThread({ ..._thread, messages: _thread.messages ?? [] });
        setParticipants((_thread.participants as Participant[]) ?? []);
      } catch (e) {
        if (!isCancelled()) {
          toast.error("Impossibile caricare la conversazione");
        }
      }
    },
    [getAccessTokenSilently]
  );

  useEffect(() => {
    let cancelled = false;

    (async () => {
      try {
        const accessToken = await getAccessTokenSilently();
        const response = await getThreads({ accessToken });

        if (cancelled) {
          return;
        }

        if (response.error) {
          toast.error(response.error.message);
        }

        setThreads(Array.isArray(response.data) ? (response.data as Thread[]) : []);
      } catch (e) {
        if (!cancelled) {
          toast.error("Impossibile caricare le conversazioni");
        }
      }
    })();

    return () => {
      cancelled = true;
    };
  }, [getAccessTokenSilently]);

  useEffect(() => {
    if (!threadId) {
      setThread(undefined);
      setParticipants([]);
      return;
    }

    let cancelled = false;
    loadThread(threadId, () => cancelled);

    return () => {
      cancelled = true;
    };
  }, [threadId, loadThread]);

  const refreshThread = useCallback(async () => {
    if (threadId) {
      await loadThread(threadId);
    }
  }, [threadId, loadThread]);

  return {
    thread,
    threads,
    participants,
    activeThreadId: thread?.id ?? "",
    searchContacts,
    addMessageToThread,
    refreshThread,
  };
};
