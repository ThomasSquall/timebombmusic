import { Todo } from "types/Todo";
import { useEffect, useState } from "react";
import { getTomorrowTodos } from "../../../services/todos.service";
import toast from "react-hot-toast";
import { useAuth } from "contexts/jwt-provider";

const useTodos = (): Todo[] => {
  const [todos, setTodos] = useState<Todo[]>([]);
  const { getAccessTokenSilently } = useAuth();

  useEffect(() => {
    (async () => {
      try {
        const accessToken = await getAccessTokenSilently();
        const { data, error } = await getTomorrowTodos({ accessToken });

        if (error) {
          toast.error(error.message);
          setTodos([]);
          return;
        }

        setTodos(Array.isArray(data) ? (data as Todo[]) : []);
      } catch (err) {
        console.error(err);
      }
    })();
  }, [getAccessTokenSilently, setTodos]);

  return todos;
};

export default useTodos;
