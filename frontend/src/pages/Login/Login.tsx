import React from "react";
import {
  Alert,
  Box,
  Button,
  FormHelperText,
  Link,
  TextField,
} from "@mui/material";
import {
  Link as RouterLink,
  Location,
  Navigate,
  useLocation,
  useNavigate,
} from "react-router-dom";
import { AuthLayout } from "components/layout/AuthLayout";
import { useAuth } from "../../contexts/jwt-provider";
import { useMounted } from "../../hooks/utils";
import { useFormik } from "formik";
import * as Yup from "yup";

type LoginLocationState = {
  passwordReset?: boolean;
  from?: Partial<Location>;
} | null;

/** Where to go after login: the page LoginGuard bounced us from, or "/". */
const getRedirectTarget = (state: LoginLocationState): string => {
  const from = state?.from;
  if (!from?.pathname || from.pathname === "/login") {
    return "/";
  }
  return `${from.pathname}${from.search ?? ""}${from.hash ?? ""}`;
};

export const Login = (): React.ReactElement => {
  const isMounted = useMounted();
  const navigate = useNavigate();
  const location = useLocation();
  const locationState = location.state as LoginLocationState;
  const passwordReset = Boolean(locationState?.passwordReset);
  const redirectTo = getRedirectTarget(locationState);
  const { login, isAuthenticated, loading } = useAuth();
  const formik = useFormik({
    initialValues: {
      email: "",
      password: "",
      submit: null,
    },
    validationSchema: Yup.object({
      email: Yup.string()
        .email("Deve essere un'email valida")
        .max(255)
        .required("L'email è obbligatoria"),
      password: Yup.string().max(255).required("Password è obbligatoria"),
    }),
    onSubmit: async (values, helpers): Promise<void> => {
      try {
        const { success, error } = await login(values.email, values.password);

        if (!isMounted()) {
          return;
        }

        if (success) {
          navigate(redirectTo, { replace: true });
        } else {
          helpers.setStatus({ success: false });
          helpers.setErrors({ submit: (error ?? "Accesso non riuscito.") as any });
          helpers.setSubmitting(false);
        }
      } catch (err: any) {
        console.error(err);

        if (isMounted()) {
          helpers.setStatus({ success: false });
          helpers.setErrors({ submit: err?.message ?? "Accesso non riuscito." });
          helpers.setSubmitting(false);
        }
      }
    },
  });

  if (!loading && isAuthenticated) {
    return <Navigate to={redirectTo} replace />;
  }

  return (
    <AuthLayout title="Log in">
      {passwordReset && (
        <Alert severity="success" sx={{ mb: 1 }}>
          Password aggiornata. Accedi con la nuova password.
        </Alert>
      )}
      <form noValidate onSubmit={formik.handleSubmit}>
        <TextField
          autoFocus
          error={Boolean(formik.touched.email && formik.errors.email)}
          fullWidth
          helperText={formik.touched.email && formik.errors.email}
          label="Indirizzo email"
          margin="normal"
          name="email"
          onBlur={formik.handleBlur}
          onChange={formik.handleChange}
          type="email"
          value={formik.values.email}
        />
        <TextField
          error={Boolean(
            formik.touched.password && formik.errors.password
          )}
          fullWidth
          helperText={formik.touched.password && formik.errors.password}
          label="Password"
          margin="normal"
          name="password"
          onBlur={formik.handleBlur}
          onChange={formik.handleChange}
          type="password"
          value={formik.values.password}
        />
        {formik.errors.submit && (
          <Box sx={{ mt: 3 }}>
            <FormHelperText error>
              {formik.errors.submit as string}
            </FormHelperText>
          </Box>
        )}
        <Box sx={{ mt: 1, textAlign: "right" }}>
          <Link component={RouterLink} to="/forgot-password" variant="body2">
            Password dimenticata?
          </Link>
        </Box>
        <Box sx={{ mt: 2 }}>
          <Button
            disabled={formik.isSubmitting}
            fullWidth
            size="large"
            type="submit"
            variant="contained"
          >
            Log In
          </Button>
        </Box>
      </form>
    </AuthLayout>
  );
};

export default Login;
