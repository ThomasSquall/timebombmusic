import { useCallback, useEffect, useState } from "react";
import toast from "react-hot-toast";
import { Todo } from "types/Todo";
import { getAllTodos, getTodos } from "services/todos.service";
import { useAuth } from "contexts/jwt-provider";

type UseCalendarReturnType = {
  todos?: Todo[];
  refetch: () => Promise<void>;
};

export const useCalendar = (isAdmin: boolean | undefined): UseCalendarReturnType => {
  const [todos, setTodos] = useState<Todo[]>();

  const { getAccessTokenSilently } = useAuth();

  const refetch = useCallback(async (): Promise<void> => {
    if (isAdmin === undefined) return; // Evita di eseguire la chiamata se `isAdmin` è undefined

    try {
      const accessToken = await getAccessTokenSilently();

      const { data, error } = isAdmin
        ? await getAllTodos({ accessToken })
        : await getTodos({ accessToken });

      if (error) {
        toast.error(error.message);
        setTodos([]);
        return;
      }

      setTodos(Array.isArray(data) ? (data as Todo[]) : []);
    } catch (err) {
      console.error(err);
    }
  }, [isAdmin, getAccessTokenSilently]);

  useEffect(() => {
    void refetch();
  }, [refetch]);

  return {
    todos,
    refetch,
  };
};
